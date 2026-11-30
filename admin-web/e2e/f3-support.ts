import { rmSync } from 'node:fs'
import { resolve } from 'node:path'
import { expect, type APIRequestContext } from '@playwright/test'
import { PASSWORD } from './helpers'

/**
 * Helpers for the F3 e2e tests: they drive the REAL student-app API of the scratch backend
 * (register, upload a verification document, card activations). Test values only.
 */

const JSON_HEADERS = { Accept: 'application/json' }

/** 1×1 transparent PNG (synthetic, not a document of anyone). */
export const TINY_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
  'base64',
)

/** Minimal PDF: the server forces non-images to download. */
export const TINY_PDF = Buffer.from(
  '%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n' +
    'trailer<</Root 1 0 R>>\n%%EOF\n',
)

export function auth(token: string) {
  return { ...JSON_HEADERS, Authorization: `Bearer ${token}` }
}

export async function adminToken(request: APIRequestContext, email: string) {
  const res = await request.post('/api/admin/login', {
    headers: JSON_HEADERS,
    data: { email, password: PASSWORD },
  })
  expect(res.ok()).toBe(true)
  return ((await res.json()) as { token: string }).token
}

export async function universityId(request: APIRequestContext, token: string, name: string) {
  const res = await request.get('/api/admin/universities?page_size=100', { headers: auth(token) })
  const list = (await res.json()) as { data: { id: number; name: string }[] }
  const found = list.data.find((u) => u.name === name)
  expect(found, `seeded university ${name}`).toBeTruthy()
  return found!.id
}

export interface PublicYear {
  id: number
  code: string
  name_ar: string
  sort_order: number
}

/** Active years as the student app gets them: GET /api/app/v1/academic-years, no token. */
export async function publicYears(request: APIRequestContext): Promise<PublicYear[]> {
  const res = await request.get('/api/app/v1/academic-years', { headers: JSON_HEADERS })
  expect(res.ok(), await res.text()).toBe(true)
  return ((await res.json()) as { data: PublicYear[] }).data
}

/**
 * The year the tests use by default: the last active year in the API's order (no code is hard-coded;
 * on the seed it is the final year).
 */
export async function defaultYear(request: APIRequestContext): Promise<PublicYear> {
  const years = await publicYears(request)
  expect(years.length, 'at least one active academic year').toBeGreaterThan(0)
  return years[years.length - 1]!
}

export interface TestStudent {
  id: number
  name: string
  token: string
  phone: string
}

/** Registers a student through POST /api/student/register (the student app's call). */
export async function registerStudent(
  request: APIRequestContext,
  university: number,
  name: string,
  tag: string,
  yearCode?: string,
): Promise<TestStudent> {
  const academicYear = yearCode ?? (await defaultYear(request)).code
  const phone = `09${tag.replace(/\D/g, '').slice(-8).padStart(8, '0')}`
  const res = await request.post('/api/student/register', {
    headers: JSON_HEADERS,
    data: {
      full_name: name,
      university_number: `E2E-${tag}`,
      university_id: university,
      academic_year: academicYear,
      phone,
      email: `e2e.${tag}@example.test`,
      password: 'student-e2e-123',
    },
  })
  expect(res.status(), await res.text()).toBe(201)
  const body = (await res.json()) as { student: { id: number }; token: string }
  return { id: body.student.id, name, token: body.token, phone }
}

/** Uploads a document through POST /api/app/v1/verification (multipart, as the app does). */
export async function uploadDocument(
  request: APIRequestContext,
  student: TestStudent,
  file: { name: string; mimeType: string; buffer: Buffer },
): Promise<number> {
  const res = await request.post('/api/app/v1/verification', {
    headers: auth(student.token),
    multipart: { document_type: 'university_card', document: file },
  })
  expect(res.status(), await res.text()).toBe(201)
  return ((await res.json()) as { request_id: number }).request_id
}

/** One activation attempt through POST /api/app/v1/activations. */
export async function activate(
  request: APIRequestContext,
  student: TestStudent,
  data: { serial: string; code: string; device_id: string; method?: 'qr' | 'manual' },
) {
  return request.post('/api/app/v1/activations', {
    headers: auth(student.token),
    data: { method: 'qr', ...data },
  })
}

/**
 * Deletes every verification document from the scratch storage (uploaded by the tests or by the seed).
 * Only ever touches ./.e2e-backend-storage, never the dev backend's storage.
 */
export function deleteScratchDocuments() {
  const dir = resolve('.e2e-backend-storage/app/private/documents')
  if (!dir.includes(`${resolve('.e2e-backend-storage')}/`)) throw new Error('refusing to delete')
  rmSync(dir, { recursive: true, force: true })
}
