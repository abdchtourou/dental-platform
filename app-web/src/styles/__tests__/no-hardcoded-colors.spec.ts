import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

/**
 * F6 guard: every color lives in src/styles/tokens.css, so both themes cover the whole app. Any hex,
 * rgb()/rgba() or hsl()/hsla() literal elsewhere in src/ (components, styles, scripts, SVG assets,
 * Tailwind arbitrary values like `bg-[#fff]`) fails this test.
 */
const ROOT = resolve(__dirname, '../..')
const ALLOWED = new Set(['styles/tokens.css', 'api/schema.d.ts'])
const EXTENSIONS = /\.(vue|ts|css|svg|html)$/
// 3-digit all-numeric hashes are references like «#25» in comments, not colors.
const HEX = /(?<![\w&])#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{4}|[0-9a-fA-F]{3})\b/g
const FUNC = /\b(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch)\(/g

function files(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name)
    if (statSync(path).isDirectory()) return name === '__tests__' ? [] : files(path)
    return EXTENSIONS.test(name) ? [path] : []
  })
}

function offenders(): string[] {
  const out: string[] = []
  for (const path of files(ROOT)) {
    const rel = relative(ROOT, path).split('\\').join('/')
    if (ALLOWED.has(rel)) continue
    readFileSync(path, 'utf8')
      .split('\n')
      .forEach((line, i) => {
        const hex = (line.match(HEX) ?? []).filter((m) => !/^#\d{1,3}$/.test(m))
        const fn = line.match(FUNC) ?? []
        for (const m of [...hex, ...fn]) out.push(`${rel}:${i + 1} ${m}`)
      })
  }
  return out
}

describe('colors', () => {
  it('no hard-coded color outside src/styles/tokens.css', () => {
    expect(offenders()).toEqual([])
  })

  it('SVG icons paint with currentColor (named colors too), outside the clip-path <defs>', () => {
    const bad: string[] = []
    for (const path of files(join(ROOT, 'assets'))) {
      if (!path.endsWith('.svg')) continue
      const drawing = readFileSync(path, 'utf8').split('<defs>')[0]!
      for (const m of drawing.matchAll(/\b(?:fill|stroke)="([^"]+)"/g)) {
        if (!['none', 'currentColor'].includes(m[1]!) && !m[1]!.startsWith('url(')) {
          bad.push(`${relative(ROOT, path)} ${m[0]}`)
        }
      }
    }
    expect(bad).toEqual([])
  })

  it('the guard itself catches the usual forms', () => {
    const sample = 'bg-[#fff] color: rgb(1 2 3); fill="#0B2239" see #25'
    expect((sample.match(HEX) ?? []).filter((m) => !/^#\d{1,3}$/.test(m))).toEqual([
      '#fff',
      '#0B2239',
    ])
    expect(sample.match(FUNC)).toHaveLength(1)
  })

  it('every light token has a dark value', () => {
    const css = readFileSync(join(ROOT, 'styles/tokens.css'), 'utf8')
    const block = (selector: string) => {
      const start = css.indexOf(selector)
      return css.slice(start, css.indexOf('\n}', start))
    }
    const names = (text: string) =>
      new Set([...text.matchAll(/^\s*(--[\w-]+):/gm)].map((m) => m[1]!))
    const light = names(block(':root {'))
    const dark = names(block(":root[data-theme='dark'] {"))
    // Derived tokens (shadows, focus ring) and the print colors follow the base tokens by design.
    const derived = new Set([
      '--shadow-card',
      '--shadow-table',
      '--shadow-dialog',
      '--print-paper',
      '--print-ink',
    ])
    const missing = [...light].filter((n) => !dark.has(n) && !derived.has(n))
    expect(missing).toEqual([])
  })
})
