import { setup } from '../scripts/e2e-backend.mjs'

/** Resets the scratch database before every run (the dev database is never used by e2e). */
export default function globalSetup() {
  setup()
}
