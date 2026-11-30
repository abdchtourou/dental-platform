#!/usr/bin/env node
/**
 * Scratch backend for the e2e tests, so the dev database is never touched.
 *
 *   node scripts/e2e-backend.mjs setup   create the scratch MySQL database (if missing) and reset it
 *                                        (migrate:fresh --seed on THAT database only)
 *   node scripts/e2e-backend.mjs serve   serve the backend on 127.0.0.1:8001 against the scratch database
 *
 * Nothing in ../backend is modified: the scratch settings are environment variables, which take
 * precedence over the backend's .env. Its files (card secrets, export CSVs, logs) go to
 * ./.e2e-backend-storage (LARAVEL_STORAGE_PATH), never to the dev backend's storage folder.
 */
import { spawn, spawnSync } from 'node:child_process'
import { mkdirSync, rmSync, writeFileSync } from 'node:fs'
import { resolve } from 'node:path'

export const E2E_DB = process.env.E2E_DB_DATABASE ?? 'dental_platform_e2e'
export const E2E_PORT = process.env.E2E_API_PORT ?? '8001'
const backend = resolve(process.env.BACKEND_DIR ?? '../backend')
const storage = resolve('.e2e-backend-storage')

if (!E2E_DB.endsWith('_e2e')) {
  console.error(`Refusing: the scratch database name must end with _e2e (got ${E2E_DB}).`)
  process.exit(1)
}

const env = {
  ...process.env,
  DB_DATABASE: E2E_DB,
  LARAVEL_STORAGE_PATH: storage,
  APP_URL: `http://127.0.0.1:${E2E_PORT}`,
  QUEUE_CONNECTION: 'sync',
  CACHE_STORE: 'array',
  SESSION_DRIVER: 'array',
  // The MFA e2e test (E2E_MFA=1) needs enforcement on; everything else runs with it off.
  ADMIN_MFA_ENFORCED: process.env.E2E_MFA === '1' ? 'true' : 'false',
  // Small threshold so the large-batch (four-eyes approval) test stays fast.
  LARGE_BATCH_THRESHOLD: process.env.E2E_LARGE_BATCH_THRESHOLD ?? '25',
  LOG_CHANNEL: 'single',
}

function prepareStorage() {
  for (const dir of [
    'app/private',
    'app/public',
    'framework/cache/data',
    'framework/sessions',
    'framework/views',
    'logs',
  ]) {
    mkdirSync(resolve(storage, dir), { recursive: true })
  }
}

function artisan(args) {
  const r = spawnSync('php', ['artisan', ...args], { cwd: backend, env, stdio: 'inherit' })
  if (r.status !== 0) throw new Error(`php artisan ${args.join(' ')} failed`)
}

function createDatabase() {
  // Boots the backend with its own DB credentials and creates the scratch schema if needed.
  const script = resolve(storage, 'create-db.php')
  writeFileSync(
    script,
    `<?php
require ${JSON.stringify(resolve(backend, 'vendor/autoload.php'))};
$app = require ${JSON.stringify(resolve(backend, 'bootstrap/app.php'))};
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$c = config('database.connections.mysql');
$pdo = new PDO("mysql:host={$c['host']};port={$c['port']}", $c['username'], $c['password']);
$pdo->exec('CREATE DATABASE IF NOT EXISTS \`${E2E_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
echo "scratch database ready\\n";
`,
  )
  const r = spawnSync('php', [script], { cwd: backend, env, stdio: 'inherit' })
  if (r.status !== 0) throw new Error('could not create the scratch database')
}

/**
 * Runs ONE write statement on the SCRATCH database (e2e tests only, e.g. backdating ledger entries
 * for the overdue rule). Refuses unless the connected database name ends with _e2e, so it can never
 * touch the dev database. Bindings are passed separately (no string interpolation into SQL).
 * Returns the number of affected rows.
 */
export function scratchSql(statement, bindings = []) {
  prepareStorage()
  const script = resolve(storage, 'scratch-sql.php')
  writeFileSync(
    script,
    `<?php
require ${JSON.stringify(resolve(backend, 'vendor/autoload.php'))};
$app = require ${JSON.stringify(resolve(backend, 'bootstrap/app.php'))};
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$db = Illuminate\\Support\\Facades\\DB::connection();
if (! str_ends_with($db->getDatabaseName(), '_e2e')) { fwrite(STDERR, "refusing: not a scratch database\\n"); exit(2); }
$input = json_decode(stream_get_contents(STDIN), true);
echo $db->affectingStatement($input['sql'], $input['bindings']);
`,
  )
  const r = spawnSync('php', [script], {
    cwd: backend,
    env,
    input: JSON.stringify({ sql: statement, bindings }),
    encoding: 'utf8',
  })
  rmSync(script, { force: true })
  if (r.status !== 0) throw new Error(`scratch SQL failed: ${r.stderr}`)
  return Number(r.stdout.trim())
}

export function setup() {
  prepareStorage()
  createDatabase()
  artisan(['migrate:fresh', '--seed', '--force', '--no-interaction'])
}

/**
 * Router for PHP's built-in server: task photos (`/storage/task-images/…`, public URLs built from
 * APP_URL) are served from the SCRATCH storage, because the backend's public/storage link points at the
 * dev storage. Everything else goes to Laravel's own router. Paths are confined to that one folder.
 */
function writeRouter() {
  const laravelRouter = resolve(
    backend,
    'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
  )
  const router = resolve(storage, 'router.php')
  writeFileSync(
    router,
    `<?php
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
$prefix = '/storage/task-images/';
if (str_starts_with($uri, $prefix)) {
    $root = realpath(${JSON.stringify(resolve(storage, 'app/public/task-images'))});
    $file = $root ? realpath($root . '/' . substr($uri, strlen($prefix))) : false;
    if ($file && str_starts_with($file, $root . DIRECTORY_SEPARATOR) && is_file($file)) {
        $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'];
        header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        return true;
    }
    http_response_code(404);
    return true;
}
return require ${JSON.stringify(laravelRouter)};
`,
  )
  return router
}

export function serve() {
  prepareStorage()
  const router = writeRouter()
  const child = spawn(
    'php',
    [
      // Fill $_ENV so Laravel sees LARAVEL_STORAGE_PATH (the built-in server leaves it empty by default).
      '-d',
      'variables_order=EGPCS',
      '-S',
      `127.0.0.1:${E2E_PORT}`,
      router,
    ],
    { cwd: resolve(backend, 'public'), env, stdio: 'inherit' },
  )
  const stop = () => child.kill('SIGTERM')
  process.on('SIGINT', stop)
  process.on('SIGTERM', stop)
  child.on('exit', (code) => process.exit(code ?? 0))
}

const command = process.argv[2]
if (command === 'setup') setup()
else if (command === 'serve') serve()
