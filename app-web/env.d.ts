/// <reference types="vite/client" />
/// <reference types="vite-svg-loader" />

interface ImportMetaEnv {
  /** Base URL of the API as seen by the browser. Default `/api` (proxied by Vite in development). */
  readonly VITE_API_BASE_URL?: string
  /** Where the Vite dev/preview server forwards `/api`. Default http://127.0.0.1:8000. */
  readonly VITE_DEV_API_PROXY_TARGET?: string
}

interface ImportMeta {
  readonly env: ImportMetaEnv
}
