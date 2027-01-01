/**
 * Makes the certificate `npm run dev:phone` serves https with, for this computer's current addresses.
 * It is self-signed, so the phone shows a warning once. Needs openssl (it comes with Git for Windows).
 */
import { execFileSync } from 'node:child_process'
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { networkInterfaces } from 'node:os'
import { fileURLToPath } from 'node:url'

const dir = fileURLToPath(new URL('../.cert/', import.meta.url))
const ips = Object.values(networkInterfaces())
  .flat()
  .filter((a) => a.family === 'IPv4')
  .map((a) => a.address)
const names = ['DNS:localhost', ...ips.map((ip) => `IP:${ip}`)].join(',')

// Kept while the addresses stay the same, so the phone does not ask again.
const made = `${dir}names.txt`
if (!existsSync(made) || readFileSync(made, 'utf8') !== names) {
  mkdirSync(dir, { recursive: true })
  const gitOpenssl = 'C:/Program Files/Git/mingw64/bin/openssl.exe'
  execFileSync(
    existsSync(gitOpenssl) ? gitOpenssl : 'openssl',
    [
      ...['req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '365'],
      ...['-keyout', `${dir}key.pem`, '-out', `${dir}cert.pem`],
      ...['-subj', '/CN=localhost', '-addext', `subjectAltName=${names}`],
    ],
    { stdio: ['ignore', 'ignore', 'pipe'] },
  )
  writeFileSync(made, names)
}
