// Plain Node, no deps — checks src/locales/en.json and km.json for:
//   1. exact flattened-key parity (every dotted path in one exists in the other)
//   2. Khmer-script digits (០-៩) in km.json, which must use plain 0-9 instead
//
// Run from frontend/: npm run check:i18n

import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { dirname, join } from 'node:path'

const __dirname = dirname(fileURLToPath(import.meta.url))
const EN_PATH = join(__dirname, '..', 'src', 'locales', 'en.json')
const KM_PATH = join(__dirname, '..', 'src', 'locales', 'km.json')

const KHMER_DIGIT_RE = /[០-៩]/

function loadJson(path) {
  return JSON.parse(readFileSync(path, 'utf8'))
}

// Flattens { a: { b: 'x', c: ['y'] } } -> { 'a.b': 'x', 'a.c': ['y'] }.
// Arrays are treated as leaf values (not walked into), same as how vue-i18n
// treats them — a key never resolves through an array index.
function flatten(obj, prefix = '', out = {}) {
  for (const [key, value] of Object.entries(obj)) {
    const path = prefix ? `${prefix}.${key}` : key
    if (value !== null && typeof value === 'object' && !Array.isArray(value)) {
      flatten(value, path, out)
    } else {
      out[path] = value
    }
  }
  return out
}

function main() {
  const en = flatten(loadJson(EN_PATH))
  const km = flatten(loadJson(KM_PATH))

  const enKeys = new Set(Object.keys(en))
  const kmKeys = new Set(Object.keys(km))

  const missingInKm = [...enKeys].filter(k => !kmKeys.has(k)).sort()
  const missingInEn = [...kmKeys].filter(k => !enKeys.has(k)).sort()

  const khmerDigitOffenders = Object.entries(km)
    .filter(([, value]) => typeof value === 'string' && KHMER_DIGIT_RE.test(value))
    .map(([key, value]) => ({ key, value }))

  let ok = true

  if (missingInKm.length) {
    ok = false
    console.error(`\n✗ ${missingInKm.length} key(s) in en.json missing from km.json:`)
    missingInKm.forEach(k => console.error(`    ${k}`))
  }

  if (missingInEn.length) {
    ok = false
    console.error(`\n✗ ${missingInEn.length} key(s) in km.json missing from en.json:`)
    missingInEn.forEach(k => console.error(`    ${k}`))
  }

  if (khmerDigitOffenders.length) {
    ok = false
    console.error(`\n✗ ${khmerDigitOffenders.length} km.json value(s) use Khmer-script digits (០-៩) instead of 0-9:`)
    khmerDigitOffenders.forEach(({ key, value }) => console.error(`    ${key}: "${value}"`))
  }

  if (!ok) {
    console.error(
      `\nFix the above, then re-run \`npm run check:i18n\` until it prints OK.\n`
    )
    process.exit(1)
  }

  console.log(`OK — ${enKeys.size} keys, exact parity, no Khmer-script digits in km.json.`)
}

main()
