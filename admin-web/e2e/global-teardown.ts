import { readdirSync, rmSync } from 'node:fs'
import { resolve } from 'node:path'
import { deleteScratchDocuments } from './f3-support'

/**
 * After every run, delete what the tests left in the SCRATCH storage (./.e2e-backend-storage only,
 * never the dev backend's storage): verification documents (uploaded by the F3/F4 tests or written by
 * the seed), card secrets and export files of the batches the tests created, task photos, and helper
 * scripts.
 */
export default function globalTeardown() {
  deleteScratchDocuments()
  const root = resolve('.e2e-backend-storage')
  for (const dir of [
    'app/private/card-secrets',
    'app/private/card-exports',
    'app/public/task-images',
  ]) {
    const path = resolve(root, dir)
    try {
      for (const file of readdirSync(path))
        rmSync(resolve(path, file), { recursive: true, force: true })
    } catch {
      // folder missing: nothing to clean
    }
  }
  for (const file of ['create-db.php', 'scratch-sql.php', 'router.php'])
    rmSync(resolve(root, file), { force: true })
}
