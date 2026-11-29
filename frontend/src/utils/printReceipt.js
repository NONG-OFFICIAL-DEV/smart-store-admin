// composables/useReceipt.js
// ─────────────────────────────────────────────────────────────────────────────
// Real thermal-printer output (ESC/POS), ported from retail-pos's
// printReceipt.js — same QZ Tray (desktop) / WebUSB (Android) auto-detect,
// same canvas-rasterized Khmer text (thermal printers have no Khmer glyphs).
// Adapted for this app: currency comes from the tenant's own setting (USD or
// KHR) instead of being hardcoded to Riel, and the printer name is passed in
// per call (branch.printer_name) instead of one hardcoded constant — this
// app is multi-tenant/multi-branch, each branch's till may have its own
// printer registered in QZ Tray.
// ─────────────────────────────────────────────────────────────────────────────

import { ref } from 'vue'
import { formatCurrency, formatKHR } from '@nong-official-dev/core'
import { useAuthStore } from '@/stores/authStore'
import i18n from '@/plugins/i18n'

// Lazy load qz-tray
let _qz = null
async function getQz() {
  if (_qz) return _qz
  try {
    const mod = await import('qz-tray')
    _qz = mod.default ?? mod
    return _qz
  } catch (_) {
    return null
  }
}

// ─────────────────────────────────────────────────────────────────────────────
// CONFIG
// ─────────────────────────────────────────────────────────────────────────────
const PAPER_WIDTH_PX = 576 // 80mm @203dpi (approx)
const CHAR_WIDTH = 48

// ─────────────────────────────────────────────────────────────────────────────
// ESC/POS constants
// ─────────────────────────────────────────────────────────────────────────────
const LF = '\x0A'

// ESC p 0 25 250 — the standard "kick drawer pin 0" pulse command most
// thermal printers with an RJ11/RJ12 cash-drawer port support: pulse ON for
// 25*2=50ms, OFF for 250*2=500ms (conventional default timings; printers
// that need different timings for their specific drawer solenoid are rare
// enough that this isn't exposed as a setting). Byte form for WebUSB,
// string form (same bytes, as JS escape sequences) for QZ Tray's raw
// 'command' format — both MUST stay in sync if ever changed.
const DRAWER_KICK_BYTES = [0x1b, 0x70, 0x00, 0x19, 0xfa]
const DRAWER_KICK_COMMAND = '\x1B\x70\x00\x19\xFA'

// ─────────────────────────────────────────────────────────────────────────────
// Order type / payment labels (Khmer + English)
// ─────────────────────────────────────────────────────────────────────────────
const ORDER_TYPE_LABEL = {
  dine_in: 'ញ៉ាំនៅហាង / Dine In',
  takeaway: 'យកទៅ / Takeaway',
  delivery: 'ដឹកជញ្ជូន / Delivery'
}
// Kitchen/bar ticket title — same template, same layout, just the one
// word (and which items were routed to it) differs between roles. See
// Settings > Printing for the category-to-role assignment this titling
// is driven by.
const TICKET_ROLE_TITLE = { kitchen: 'KITCHEN', bar: 'BAR' }
const PAY_LABEL = {
  cash: 'សាច់ប្រាក់ / Cash',
  card: 'កាត / Card',
  qr_code: 'QR Code',
  qr: 'QR',
  online: 'ផ្ទេរប្រាក់ / Transfer',
  transfer: 'ផ្ទេរប្រាក់ / Transfer'
}

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────
const hasKhmer = s => /[ក-៿]/.test(s ?? '')
const isAndroid = () => /android/i.test(navigator.userAgent)
const line = () => '-'.repeat(CHAR_WIDTH) + LF
const dLine = () => '='.repeat(CHAR_WIDTH) + LF

// The WebUSB/QZ Tray paths rasterize text onto a <canvas> — unlike normal
// DOM text, canvas fillText() does NOT wait for a webfont to finish
// loading; drawing before it's ready silently falls back to a default
// system font and never retries, baking that wrong font into the
// printed bitmap forever. Called once before any canvas-based print starts.
let fontsLoadPromise = null
function ensureFontsLoaded() {
  if (!fontsLoadPromise) {
    fontsLoadPromise = Promise.all([
      document.fonts.load('700 24px Inter'),
      document.fonts.load('400 24px Inter'),
      document.fonts.load('400 24px "Noto Sans Khmer"'),
      document.fonts.load('700 24px "Noto Sans Khmer"')
    ])
      .then(() => document.fonts.ready)
      .catch(() => {
        // Best-effort — proceed with whatever's available rather than
        // blocking the print entirely on a font CDN hiccup.
      })
  }
  return fontsLoadPromise
}

// ── Auto-reconnect to previously paired USB printer ───────────────────────
async function autoConnectUsb(state) {
  try {
    const devices = await navigator.usb.getDevices()
    if (!devices.length) return false
    const dev = devices[0]
    await dev.open()
    if (dev.configuration === null) await dev.selectConfiguration(1)
    const found = findBulkOutEndpoint(dev)
    if (!found) return false
    await dev.claimInterface(found.interfaceNumber)
    state.usbDevice.value = { dev, ...found }
    state.usbConnected.value = true
    state.printMethod.value = 'usb'
    return true
  } catch (e) {
    console.warn('[useReceipt] autoConnectUsb failed:', e.message)
    return false
  }
}

// ─────────────────────────────────────────────────────────────────────────────
// Canvas → ESC/POS raster image
// Works for BOTH QZ Tray (desktop) and WebUSB (Android)
// ─────────────────────────────────────────────────────────────────────────────
function textToEscPosImage(text, { bold = false, fontSize = 22, align = 'left' } = {}) {
  const canvas = document.createElement('canvas')
  const lineH = fontSize + 10
  canvas.width = PAPER_WIDTH_PX
  const fontStr = (bold ? 'bold ' : '') + `${fontSize}px Inter, "Noto Sans Khmer", Arial, sans-serif`
  const ctx = canvas.getContext('2d')
  ctx.font = fontStr

  // Word wrap
  const words = text.split(' ')
  const lines = []
  let cur = ''
  for (const w of words) {
    const test = cur ? cur + ' ' + w : w
    if (ctx.measureText(test).width > PAPER_WIDTH_PX - 8) {
      if (cur) lines.push(cur)
      cur = w
    } else {
      cur = test
    }
  }
  if (cur) lines.push(cur)

  canvas.height = Math.max(1, lines.length * lineH + 4)
  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.fillStyle = '#000'
  ctx.font = fontStr
  ctx.textBaseline = 'top'

  lines.forEach((ln, i) => {
    const tw = ctx.measureText(ln).width
    let x = 4
    if (align === 'center') x = Math.max(0, (PAPER_WIDTH_PX - tw) / 2)
    if (align === 'right') x = Math.max(0, PAPER_WIDTH_PX - tw - 4)
    ctx.fillText(ln, x, i * lineH + 2)
  })

  return canvasToRaster(canvas)
}

function canvasToRaster(canvas) {
  const ctx = canvas.getContext('2d')
  const { width, height } = canvas
  const imgData = ctx.getImageData(0, 0, width, height).data
  const bytesPerRow = Math.ceil(width / 8)
  const rows = []

  for (let y = 0; y < height; y++) {
    const row = new Uint8Array(bytesPerRow)
    for (let x = 0; x < width; x++) {
      const idx = (y * width + x) * 4
      const lum = 0.299 * imgData[idx] + 0.587 * imgData[idx + 1] + 0.114 * imgData[idx + 2]
      if (lum < 160) row[Math.floor(x / 8)] |= 0x80 >> x % 8
    }
    rows.push(row)
  }

  const xL = bytesPerRow & 0xff
  const xH = (bytesPerRow >> 8) & 0xff
  const yL = height & 0xff
  const yH = (height >> 8) & 0xff
  const out = [0x1d, 0x76, 0x30, 0x00, xL, xH, yL, yH]
  for (const row of rows) out.push(...row)
  return out
}

// Draws a table row with fixed pixel positions for perfect alignment
function tableRowToEscPosImage(cols, { bold = false, fontSize = 20, marginTop = 10 } = {}) {
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')
  const lineH = fontSize + marginTop + 10

  canvas.width = PAPER_WIDTH_PX
  canvas.height = lineH

  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.fillStyle = '#000'
  ctx.font = `${bold ? 'bold ' : ''}${fontSize}px Inter, "Noto Sans Khmer", Arial, sans-serif`
  ctx.textBaseline = 'bottom'
  const drawY = canvas.height - 5

  const colNameX = 4
  const colQtyX = PAPER_WIDTH_PX * 0.52
  const colTotalX = PAPER_WIDTH_PX - 4

  ctx.textAlign = 'left'
  ctx.fillText(cols[0], colNameX, drawY)
  ctx.textAlign = 'left'
  ctx.fillText(cols[1], colQtyX, drawY)
  ctx.textAlign = 'right'
  ctx.fillText(cols[2], colTotalX, drawY)

  return canvasToRaster(canvas)
}

function totalsRowToEscPosImage(label, value, { bold = false, fontSize = 20, marginTop = 8 } = {}) {
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')
  const lineH = fontSize + marginTop + 10

  canvas.width = PAPER_WIDTH_PX
  canvas.height = lineH

  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.fillStyle = '#000'
  ctx.font = `${bold ? 'bold ' : ''}${fontSize}px Inter, "Noto Sans Khmer", Arial, sans-serif`
  ctx.textBaseline = 'bottom'

  const drawY = canvas.height - 5

  ctx.textAlign = 'left'
  ctx.fillText(label, 4, drawY)
  ctx.textAlign = 'right'
  ctx.fillText(value, PAPER_WIDTH_PX - 4, drawY)

  return canvasToRaster(canvas)
}

// Renders the WHOLE header info block (Order #/Date/Cashier/Type/Table/
// Customer) as ONE image. Mixing raw ESC/POS text rows (printer's built-in
// Font A, 12x24 dots) with an image row at a different canvas font size is
// what made "Type:" print visibly smaller than "Order #:"/"Date:"/
// "Table:" — rendering every row of this block together, same font/size,
// removes the mismatch structurally instead of trying to hand-match sizes
// between two completely different rendering paths. fontSize 24 / lineH 30
// approximates Font A's 12x24-dot glyph height on this 576-dot-wide paper.
function buildHeaderInfoImage(rows, { fontSize = 24, lineHeight = 30 } = {}) {
  const canvas = document.createElement('canvas')
  const ctx = canvas.getContext('2d')
  canvas.width = PAPER_WIDTH_PX
  canvas.height = rows.length * lineHeight

  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.fillStyle = '#000'
  ctx.font = `${fontSize}px Inter, "Noto Sans Khmer", Arial, sans-serif`
  ctx.textBaseline = 'bottom'

  rows.forEach(({ label, value }, i) => {
    const drawY = (i + 1) * lineHeight - 5
    ctx.textAlign = 'left'
    ctx.fillText(label, 4, drawY)
    ctx.textAlign = 'right'
    ctx.fillText(value, PAPER_WIDTH_PX - 4, drawY)
  })

  return canvasToRaster(canvas)
}

// ─────────────────────────────────────────────────────────────────────────────
// Build receipt totals — `money` is injected so it reflects the tenant's
// actual currency (USD/KHR), not a hardcoded one.
// ─────────────────────────────────────────────────────────────────────────────
function buildTotals(r) {
  const items = r.items ?? []
  const subtotal = parseFloat(r.subtotal ?? items.reduce((s, i) => s + i.qty * i.unit_price, 0))
  const discount = parseFloat(r.discount ?? 0)
  const tax = parseFloat(r.tax ?? 0)
  const serviceCharge = parseFloat(r.service_charge ?? 0)
  const total = parseFloat(r.total ?? subtotal - discount + tax + serviceCharge)
  const cash = parseFloat(r.cash_tendered ?? 0)
  const change = parseFloat(r.change_given ?? 0)
  const payLbl = PAY_LABEL[r.payment_method] ?? r.payment_method ?? '-'
  return { items, subtotal, discount, tax, serviceCharge, total, cash, change, payLbl }
}

// Resolves which role ticket each order_ticket item belongs to, from
// Settings > Printing's category assignment (branch.printing_settings).
// Kitchen/bar are mutually exclusive per item — a category in BOTH lists
// (the Settings page's own overlap warning) or in NEITHER resolves to
// kitchen, same "unassigned defaults to kitchen" rule as the Settings
// page describes. Labels is a separate/orthogonal list — an item can
// print on a role ticket AND a cup label at the same time. A disabled
// role gets an empty array (never redirects its items elsewhere), so the
// caller's "skip a role with no items" check also naturally covers "this
// role is off".
export function splitTicketItemsByRole(items, printingSettings) {
  const settings = printingSettings ?? {}
  const kitchenCfg = settings.kitchen ?? {}
  const barCfg = settings.bar ?? {}
  const labelsCfg = settings.labels ?? {}

  const kitchenIds = new Set(kitchenCfg.category_ids ?? [])
  const barIds = new Set(barCfg.category_ids ?? [])
  const labelIds = new Set(labelsCfg.category_ids ?? [])

  const kitchenItems = []
  const barItems = []
  const labelItems = []

  for (const item of items ?? []) {
    const categoryId = item.category_id
    const isBar = categoryId != null && barIds.has(categoryId) && !kitchenIds.has(categoryId)
    if (isBar) barItems.push(item)
    else kitchenItems.push(item)

    if (categoryId != null && labelIds.has(categoryId)) labelItems.push(item)
  }

  return {
    kitchen: kitchenCfg.enabled ? kitchenItems : [],
    bar: barCfg.enabled ? barItems : [],
    labels: labelsCfg.enabled ? labelItems : []
  }
}

// Only USD/KHR are wired up anywhere in this app today (tenant currency
// setting, exchange rate, every print template) — but received_amounts
// itself is a currency-code => amount MAP (not fixed received_usd/
// received_khr columns), so a future currency is just a new key here and
// a new formatter entry, not a schema change. CURRENCY_ORDER controls
// display order only; an unknown code still prints (raw number + code)
// rather than silently vanishing.
const CURRENCY_FORMATTERS = { USD: formatCurrency, KHR: formatKHR }
const CURRENCY_ORDER = ['USD', 'KHR']

// Single source of truth for the "what the cashier actually handed over"
// line on every printout — shows only the currencies actually present
// (never a converted "other currency" figure synthesized from the total,
// which used to print the total twice, e.g. "$3.20 + 13,100 ៛" for an
// exact single-currency cash payment).
export function formatReceivedAmounts(receivedAmounts) {
  const entries = Object.entries(receivedAmounts || {}).filter(([, amount]) => Number(amount) > 0)
  if (!entries.length) return formatCurrency(0)

  entries.sort(([a], [b]) => {
    const ai = CURRENCY_ORDER.indexOf(a)
    const bi = CURRENCY_ORDER.indexOf(b)
    return (ai === -1 ? CURRENCY_ORDER.length : ai) - (bi === -1 ? CURRENCY_ORDER.length : bi)
  })

  return entries
    .map(([code, amount]) => (CURRENCY_FORMATTERS[code] ?? (v => `${v} ${code}`))(Number(amount)))
    .join(' + ')
}

// Shared by every print path (WebUSB bytes, QZ Tray PNG, browser HTML) so
// the dual-currency Received/Change figures and the Total(other)/Exchange
// Rate rows can never drift between renderers the way they used to.
function buildCurrencyFigures(r, authStore, money) {
  const rate = Number(r.exchange_rate) > 0 ? Number(r.exchange_rate) : Number(authStore.posSettings?.khr_exchange_rate) || 4100
  const rateDisplay = new Intl.NumberFormat('en-US').format(rate)

  function otherCurrency(amountBase) {
    if (authStore.currency === 'KHR') return formatCurrency(Number(amountBase || 0) / rate)
    const rounding = Number(authStore.posSettings?.khr_rounding) || 100
    const raw = Number(amountBase || 0) * rate
    return formatKHR(Math.round(raw / rounding) * rounding)
  }

  const otherCurrencyLabel = authStore.currency === 'KHR' ? 'Total (USD) / សរុប ($)' : 'Total (KHR) / សរុប (៛)'

  // Change is still shown specifically in KHR — physical change for a
  // USD-base sale is conventionally given in riel since USD coins aren't
  // practically used for small change.
  function changeInKhr(changeGiven) {
    return authStore.currency === 'KHR' ? money(changeGiven) : otherCurrency(changeGiven)
  }

  return { rate, rateDisplay, otherCurrency, otherCurrencyLabel, changeInKhr }
}

// Single source of truth for an item's options line on EVERY printout
// (kitchen ticket, bill, receipt, reprint) — "Label: Value" pairs (e.g.
// "Size: S", "Sugar: 55%"), joined with a plain ASCII separator. A plain
// pipe, not a middle-dot — the WebUSB path sends ASCII-only text straight
// through as raw bytes (no canvas rasterization) whenever a line has no
// Non-ASCII in it, and a non-ASCII separator byte gets reinterpreted by
// whatever single-byte code page the printer's firmware uses, printing as
// a garbled, unrelated glyph instead of a dot/bullet. This is why the
// WebUSB routing check below was widened from "has Khmer" to "has ANY
// non-ASCII character" — a Latin-only line with a bullet in it used to
// slip through as raw bytes too.
const KITCHEN_OPTION_SEPARATOR = ' | '
const RECEIPT_OPTION_SEPARATOR = ' • '

// A free-typed custom value (e.g. a sugar-level group) is just a bare
// number/percentage with no other context — "55" or "55%" alone means
// nothing on a receipt, so it keeps its group label ("Sugar 55%"). Every
// other choice (size, named modifier picks) already reads fine as a bare
// value ("L", "Less Sweet", "Pearl") and showing "Group: value" for those
// would just be label noise the reference design doesn't have.
const isCustomNumberValue = c => c.label && /^\d+(\.\d+)?%?$/.test(String(c.value ?? '').trim())

// Single source of truth for an item's options line on EVERY printout
// (kitchen ticket, bill, receipt, reprint). `money` is optional — pass it
// to show a price suffix on a priced option (receipt/bill); omit it for
// the kitchen ticket, which never shows prices.
//   style: 'kitchen' (default) — "Label: Value" pairs, joined by " | ".
//   style: 'receipt' — bare values (custom numbers keep their label),
//     joined by " • ", matching the reference receipt design.
export function formatItemOptions(item, { style = 'kitchen', money } = {}) {
  const customizations = item.customizations ?? []
  if (style === 'receipt') {
    return customizations
      .map(c => {
        const text = isCustomNumberValue(c) ? `${c.label} ${c.value}` : c.value
        return c.price && money ? `${text} +${money(c.price)}` : text
      })
      .join(RECEIPT_OPTION_SEPARATOR)
  }
  return customizations
    .map(c => {
      const text = c.label ? `${c.label}: ${c.value}` : c.value
      return c.price && money ? `${text} +${money(c.price)}` : text
    })
    .join(KITCHEN_OPTION_SEPARATOR)
}

// ─────────────────────────────────────────────────────────────────────────────
// Build shared byte array — used by BOTH QZ Tray and WebUSB
// Khmer text → canvas raster image bytes (works on any printer)
// ASCII text → raw charCodeAt bytes
// ─────────────────────────────────────────────────────────────────────────────
function buildBytes(r, money) {
  const authStore = useAuthStore()
  const { items, subtotal, discount, tax, serviceCharge, total, payLbl } = buildTotals(r)

  const bytes = []
  const b = arr => bytes.push(...arr)

  // ASCII text → raw bytes
  const t = str => {
    for (let i = 0; i < str.length; i++) bytes.push(str.charCodeAt(i) & 0xff)
  }

  // Khmer or mixed text → canvas raster image bytes
  const img = (text, opts = {}) => b(textToEscPosImage(text, opts))

  const E = 0x1b
  const G = 0x1d

  // ── INIT ──
  b([E, 0x40])

  // ── HEADER ──
  b([E, 0x61, 0x01]) // center
  if (hasKhmer(r.branch_name)) {
    img(r.branch_name ?? 'MY STORE', { bold: true, fontSize: 26, align: 'center' })
  } else {
    b([E, 0x45, 0x01, E, 0x21, 0x10]) // bold + double height
    t((r.branch_name ?? 'MY STORE') + '\n')
    b([E, 0x21, 0x00, E, 0x45, 0x00])
  }
  if (r.branch_address) {
    if (hasKhmer(r.branch_address)) {
      img(r.branch_address, { fontSize: 18, align: 'center' })
    } else {
      t(r.branch_address + '\n')
    }
  }
  if (r.branch_phone) t('Tel: ' + r.branch_phone + '\n')

  // ── ORDER INFO ──
  // One image for the whole block (see buildHeaderInfoImage()) — every row
  // the same font/size regardless of whether its value contains Khmer, so
  // "Type:" can't print smaller than "Order #:"/"Date:"/"Table:" again.
  b([E, 0x61, 0x00]) // left
  t(line())
  const infoRows = [
    { label: 'Order # / លេខបញ្ជាទិញ:', value: r.order_number ?? '-' }
  ]
  if (r.branch_name) infoRows.push({ label: 'Branch / សាខា:', value: r.branch_name })
  infoRows.push({ label: 'Date / កាលបរិច្ឆេទ:', value: r.printed_at ?? r.date ?? new Date().toLocaleString() })
  if (r.cashier && authStore.posSettings?.show_cashier_name) {
    infoRows.push({ label: 'Cashier / អ្នកគិតលុយ:', value: r.cashier })
  }
  if (r.order_type && authStore.posSettings?.show_order_type) {
    infoRows.push({ label: 'Type:', value: ORDER_TYPE_LABEL[r.order_type] ?? r.order_type })
  }
  if (r.table_number) infoRows.push({ label: 'Table / តុ:', value: String(r.table_number) })
  if (r.customer_name) infoRows.push({ label: 'Customer / អតិថិជន:', value: r.customer_name })
  b(buildHeaderInfoImage(infoRows))
  t(line())

  // ── ITEMS TABLE HEADER ──
  b([E, 0x61, 0x00]) // left
  b(tableRowToEscPosImage(['Name/ឈ្មោះ', 'Qty/ចំនួន', 'Total/សរុប'], { bold: true, fontSize: 18 }))
  t(line())

  // ── ITEMS ──
  for (const item of items) {
    const label = item.name ?? ''
    const qtyStr = `${item.qty} x ${money(item.unit_price)}`
    const totalAmt = money(item.total_price ?? item.qty * item.unit_price)

    b(tableRowToEscPosImage([label, qtyStr, totalAmt], { fontSize: 24, marginTop: 15 }))

    // Always rasterized (never the raw-byte t() path), even for a plain
    // ASCII single value like "L" — otherwise it prints at the printer's
    // own uncontrolled default size/indent instead of this fontSize: 18,
    // which is exactly what made a size-only option look bigger and more
    // indented than a multi-option line (the only thing that used to
    // route a Latin-only line through img() was a non-ASCII separator).
    const optionsLine = formatItemOptions(item, { style: 'receipt', money })
    if (optionsLine) img('  ' + optionsLine, { fontSize: 18 })
    if (item.note) img('  ' + `Note: ${item.note}`, { fontSize: 18 })
  }

  // ── TOTALS ──
  const { rateDisplay, otherCurrency, otherCurrencyLabel, changeInKhr } = buildCurrencyFigures(r, authStore, money)

  t(line())
  b(totalsRowToEscPosImage('Subtotal / សរុបរង:', money(subtotal)))

  if (discount > 0) {
    b(totalsRowToEscPosImage('Discount / បញ្ចុះតម្លៃ:', '-' + money(discount)))
  }
  if (tax > 0) {
    b(totalsRowToEscPosImage('Tax / ពន្ធ:', money(tax)))
  }
  if (serviceCharge > 0) {
    b(totalsRowToEscPosImage('Service Charge / ថ្លៃសេវា:', money(serviceCharge)))
  }

  t(dLine())
  b(totalsRowToEscPosImage('Total / សរុប:', money(total), { bold: true, fontSize: 26, marginTop: 12 }))
  b(totalsRowToEscPosImage(otherCurrencyLabel + ':', otherCurrency(total)))
  b(totalsRowToEscPosImage('Exchange Rate / អត្រាប្តូរប្រាក់:', `$1 = ${rateDisplay} ៛`))
  t(dLine())

  // ── PAYMENT ── pay-later has nothing to report yet; flag it clearly
  // instead of printing a payment method that was never actually taken.
  // Labels/branching mirror buildReceiptHtml() exactly — same wording,
  // same per-method rows, so a receipt reads identically regardless of
  // which transport actually printed it.
  if (r.payment_method === 'pay_later') {
    b(totalsRowToEscPosImage('Not Paid Yet / មិនទាន់បង់ប្រាក់', '', { bold: true }))
  } else if (r.payment_method === 'cash') {
    b(totalsRowToEscPosImage('Cash / សាច់ប្រាក់:', money(total)))
    b(totalsRowToEscPosImage('Received / ទទួលបាន:', formatReceivedAmounts(r.received_amounts)))
    b(totalsRowToEscPosImage('Change / ប្រាក់អាប់:', changeInKhr(r.change_given), { bold: true }))
  } else if (r.payment_method === 'qr_code' || r.payment_method === 'qr') {
    b(totalsRowToEscPosImage('Paid by QR / បង់តាម QR:', money(total)))
    if (r.reference) b(totalsRowToEscPosImage('Ref / លេខយោង:', r.reference))
  } else if (r.payment_method === 'card') {
    b(totalsRowToEscPosImage('Card / កាត:', money(total)))
    if (r.reference) b(totalsRowToEscPosImage('Approval / លេខអនុម័ត:', r.reference))
  } else if (r.payment_method) {
    b(totalsRowToEscPosImage('Payment / បង់:', payLbl))
  }

  // ── LOYALTY ── only present when a customer was attached to the sale.
  if (r.loyalty_stamps_earned != null) {
    t(line())
    b(totalsRowToEscPosImage('Stamps earned / ពិន្ទុទទួលបាន:', '+' + r.loyalty_stamps_earned))
    if (r.loyalty_new_balance != null) {
      b(totalsRowToEscPosImage('New balance / សមតុល្យថ្មី:', String(r.loyalty_new_balance)))
    }
  }

  // ── QUEUE NUMBER (smaller on the receipt than the kitchen ticket's) ──
  if (r.queue_number_display && authStore.posSettings?.show_queue_number) {
    t(line())
    b([E, 0x61, 0x01]) // center
    img(r.queue_number_display, { bold: true, fontSize: 42, align: 'center' })
    img('លេខរងចាំ / Ticket No.', { fontSize: 14, align: 'center' })
  }

  // ── FOOTER ──
  t(line())
  b([E, 0x61, 0x01]) // center
  t('Thank you for your purchase!\n')
  img('អរគុណសម្រាប់ការទិញ!', { fontSize: 20, align: 'center' })
  t('\n\n\n')
  b([G, 0x56, 0x41, 0x05]) // cut

  return new Uint8Array(bytes)
}

// ─────────────────────────────────────────────────────────────────────────────
// QZ Tray — whole-receipt-as-one-image renderer.
//
// QZ Tray (desktop print spooler) does NOT pass a mixed stream of raw
// ESC/POS command bytes + plain-ASCII text bytes + embedded raster-image
// bytes through to the printer faithfully the way WebUSB does (WebUSB talks
// straight to the printer's bulk endpoint; QZ's default raw/base64 job gets
// re-interpreted somewhere in the spooler/driver layer, garbling every
// byte it touches — not just the Khmer raster data). Rendering the ENTIRE
// receipt onto one canvas and sending it as a single ESC/POS raster image
// sidesteps this: there is no text for anything downstream to mis-encode.
// buildBytes()/printUsb() (WebUSB) is untouched — it already works.
// ─────────────────────────────────────────────────────────────────────────────
function wrapLines(ctx, text, fontSize, bold) {
  ctx.font = `${bold ? 'bold ' : ''}${fontSize}px Inter, "Noto Sans Khmer", Arial, sans-serif`
  const words = (text ?? '').split(' ')
  const lines = []
  let cur = ''
  for (const w of words) {
    const test = cur ? cur + ' ' + w : w
    if (ctx.measureText(test).width > PAPER_WIDTH_PX - 8) {
      if (cur) lines.push(cur)
      cur = w
    } else {
      cur = test
    }
  }
  if (cur) lines.push(cur)
  return lines
}

const FONT_STACK = 'Inter, "Noto Sans Khmer", Arial, sans-serif'

// Builds one tall canvas top-to-bottom in two passes: first collect "ops"
// (each knows its own height + how to draw itself), then lay them out once
// the total height is known — same content/formatting as buildBytes(),
// just rendered as pixels instead of bytes, so Khmer and ASCII are handled
// identically (no more hasKhmer() branching needed for this path).
function buildReceiptPng(r, money) {
  const authStore = useAuthStore()
  const { items, subtotal, discount, tax, serviceCharge, total, payLbl } = buildTotals(r)
  const measure = document.createElement('canvas').getContext('2d')
  const ops = []

  const addCentered = (text, { bold = false, fontSize = 20 } = {}) => {
    if (!text) return
    const lines = wrapLines(measure, text, fontSize, bold)
    const lineH = fontSize + 10
    ops.push({
      height: lines.length * lineH,
      draw: (ctx, y) => {
        ctx.font = `${bold ? 'bold ' : ''}${fontSize}px ${FONT_STACK}`
        ctx.textAlign = 'center'
        ctx.textBaseline = 'top'
        lines.forEach((ln, i) => ctx.fillText(ln, PAPER_WIDTH_PX / 2, y + i * lineH + 2))
      }
    })
  }

  const addLeft = (text, { fontSize = 20 } = {}) => {
    if (!text) return
    const lineH = fontSize + 10
    ops.push({
      height: lineH,
      draw: (ctx, y) => {
        ctx.font = `${fontSize}px ${FONT_STACK}`
        ctx.textAlign = 'left'
        ctx.textBaseline = 'top'
        ctx.fillText(text, 4, y + 2)
      }
    })
  }

  const addRow = (label, value, { bold = false, fontSize = 20, marginTop = 8 } = {}) => {
    const lineH = fontSize + marginTop + 10
    ops.push({
      height: lineH,
      draw: (ctx, y) => {
        ctx.font = `${bold ? 'bold ' : ''}${fontSize}px ${FONT_STACK}`
        ctx.textBaseline = 'bottom'
        const drawY = y + lineH - 5
        ctx.textAlign = 'left'
        ctx.fillText(label, 4, drawY)
        ctx.textAlign = 'right'
        ctx.fillText(value, PAPER_WIDTH_PX - 4, drawY)
      }
    })
  }

  const addTableRow = (cols, { bold = false, fontSize = 20, marginTop = 10 } = {}) => {
    const lineH = fontSize + marginTop + 10
    ops.push({
      height: lineH,
      draw: (ctx, y) => {
        ctx.font = `${bold ? 'bold ' : ''}${fontSize}px ${FONT_STACK}`
        ctx.textBaseline = 'bottom'
        const drawY = y + lineH - 5
        ctx.textAlign = 'left'
        ctx.fillText(cols[0], 4, drawY)
        ctx.textAlign = 'left'
        ctx.fillText(cols[1], PAPER_WIDTH_PX * 0.52, drawY)
        ctx.textAlign = 'right'
        ctx.fillText(cols[2], PAPER_WIDTH_PX - 4, drawY)
      }
    })
  }

  const addDivider = (double = false) => {
    const h = 16
    ops.push({
      height: h,
      draw: (ctx, y) => {
        ctx.fillStyle = '#000'
        if (double) {
          ctx.fillRect(4, y + 5, PAPER_WIDTH_PX - 8, 2)
          ctx.fillRect(4, y + 9, PAPER_WIDTH_PX - 8, 2)
        } else {
          ctx.fillRect(4, y + 7, PAPER_WIDTH_PX - 8, 2)
        }
      }
    })
  }

  // ── HEADER ──
  addCentered(r.branch_name ?? 'MY STORE', { bold: true, fontSize: 26 })
  if (r.branch_address) addCentered(r.branch_address, { fontSize: 18 })
  if (r.branch_phone) addLeft('Tel: ' + r.branch_phone)
  addDivider()
  addRow('Order # / លេខបញ្ជាទិញ:', r.order_number ?? '-')
  if (r.branch_name) addRow('Branch / សាខា:', r.branch_name)
  addRow('Date / កាលបរិច្ឆេទ:', r.printed_at ?? r.date ?? new Date().toLocaleString())
  if (r.cashier && authStore.posSettings?.show_cashier_name) addRow('Cashier / អ្នកគិតលុយ:', r.cashier)
  if (r.order_type && authStore.posSettings?.show_order_type) addRow('Type:', ORDER_TYPE_LABEL[r.order_type] ?? r.order_type)
  if (r.table_number) addRow('Table / តុ:', String(r.table_number))
  if (r.customer_name) addRow('Customer / អតិថិជន:', r.customer_name)
  addDivider()

  // ── ITEMS ──
  addTableRow(['Name/ឈ្មោះ', 'Qty/ចំនួន', 'Total/សរុប'], { bold: true, fontSize: 18 })
  addDivider()
  for (const item of items) {
    const label = item.name ?? ''
    const qtyStr = `${item.qty} x ${money(item.unit_price)}`
    const totalAmt = money(item.total_price ?? item.qty * item.unit_price)
    addTableRow([label, qtyStr, totalAmt], { fontSize: 24, marginTop: 15 })

    const optionsLine = formatItemOptions(item, { style: 'receipt', money })
    if (optionsLine) addLeft('  ' + optionsLine, { fontSize: 18 })
    if (item.note) addLeft('  ' + `Note: ${item.note}`, { fontSize: 18 })
  }

  // ── TOTALS ──
  const { rateDisplay, otherCurrency, otherCurrencyLabel, changeInKhr } = buildCurrencyFigures(r, authStore, money)

  addDivider()
  addRow('Subtotal / សរុបរង:', money(subtotal))
  if (discount > 0) addRow('Discount / បញ្ចុះតម្លៃ:', '-' + money(discount))
  if (tax > 0) addRow('Tax / ពន្ធ:', money(tax))
  if (serviceCharge > 0) addRow('Service Charge / ថ្លៃសេវា:', money(serviceCharge))
  addDivider(true)
  addRow('Total / សរុប:', money(total), { bold: true, fontSize: 26, marginTop: 12 })
  addRow(otherCurrencyLabel + ':', otherCurrency(total))
  addRow('Exchange Rate / អត្រាប្តូរប្រាក់:', `$1 = ${rateDisplay} ៛`)
  addDivider(true)

  // ── PAYMENT ── mirrors buildReceiptHtml()/buildBytes() exactly — same
  // wording, same per-method rows, so a receipt reads identically
  // regardless of which transport actually printed it.
  if (r.payment_method === 'pay_later') {
    addRow('Not Paid Yet / មិនទាន់បង់ប្រាក់', '', { bold: true })
  } else if (r.payment_method === 'cash') {
    addRow('Cash / សាច់ប្រាក់:', money(total))
    addRow('Received / ទទួលបាន:', formatReceivedAmounts(r.received_amounts))
    addRow('Change / ប្រាក់អាប់:', changeInKhr(r.change_given), { bold: true })
  } else if (r.payment_method === 'qr_code' || r.payment_method === 'qr') {
    addRow('Paid by QR / បង់តាម QR:', money(total))
    if (r.reference) addRow('Ref / លេខយោង:', r.reference)
  } else if (r.payment_method === 'card') {
    addRow('Card / កាត:', money(total))
    if (r.reference) addRow('Approval / លេខអនុម័ត:', r.reference)
  } else if (r.payment_method) {
    addRow('Payment / បង់:', payLbl)
  }

  // ── LOYALTY ──
  if (r.loyalty_stamps_earned != null) {
    addDivider()
    addRow('Stamps earned / ពិន្ទុទទួលបាន:', '+' + r.loyalty_stamps_earned)
    if (r.loyalty_new_balance != null) addRow('New balance / សមតុល្យថ្មី:', String(r.loyalty_new_balance))
  }

  // ── QUEUE NUMBER (smaller on the receipt than the kitchen ticket's) ──
  if (r.queue_number_display && authStore.posSettings?.show_queue_number) {
    addDivider()
    addCentered(r.queue_number_display, { bold: true, fontSize: 42 })
    addCentered('លេខរងចាំ / Ticket No.', { fontSize: 14 })
  }

  // ── FOOTER ──
  addDivider()
  addCentered('Thank you for your purchase!', { fontSize: 20 })
  addCentered('អរគុណសម្រាប់ការទិញ!', { fontSize: 20 })

  // ── RENDER ──
  const PAD = 20
  const totalHeight = PAD * 2 + ops.reduce((sum, op) => sum + op.height, 0)
  const canvas = document.createElement('canvas')
  canvas.width = PAPER_WIDTH_PX
  canvas.height = Math.max(1, totalHeight)
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.fillStyle = '#000'

  let y = PAD
  for (const op of ops) {
    op.draw(ctx, y)
    y += op.height
  }

  return canvas.toDataURL('image/png').split(',')[1]
}

// A short diagnostic image — one Khmer line, used by the "Test QZ Encoding"
// button to isolate whether the image path alone renders correctly.
function buildTestKhmerPng(text) {
  const measure = document.createElement('canvas').getContext('2d')
  const fontSize = 28
  const lines = wrapLines(measure, text, fontSize, false)
  const lineH = fontSize + 10
  const PAD = 10
  const canvas = document.createElement('canvas')
  canvas.width = PAPER_WIDTH_PX
  canvas.height = PAD * 2 + lines.length * lineH
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.fillStyle = '#000'
  ctx.font = `${fontSize}px ${FONT_STACK}`
  ctx.textAlign = 'center'
  ctx.textBaseline = 'top'
  lines.forEach((ln, i) => ctx.fillText(ln, PAPER_WIDTH_PX / 2, PAD + i * lineH + 2))
  return canvas.toDataURL('image/png').split(',')[1]
}

// ─────────────────────────────────────────────────────────────────────────────
// WebUSB helpers
// ─────────────────────────────────────────────────────────────────────────────
function findBulkOutEndpoint(device) {
  for (const iface of device.configuration.interfaces) {
    for (const alt of iface.alternates) {
      for (const ep of alt.endpoints) {
        if (ep.direction === 'out' && ep.type === 'bulk') {
          return { interfaceNumber: iface.interfaceNumber, endpoint: ep }
        }
      }
    }
  }
  return null
}

// ─────────────────────────────────────────────────────────────────────────────
// Browser print (window.print(), via a hidden iframe)
//
// Printing the main page directly used to let Vuetify's dialog overlay
// (teleported outside #app, so "#app { display:none }" print CSS never
// touched it) print on top of the receipt, and could pick up whichever
// OTHER print-only copy happened to still be in the DOM at the same
// moment (e.g. BillDrawer's "bill" copy printing instead of PaymentDialog's
// own "receipt" copy, since both shared the id #receipt-print-root). A
// hidden iframe's document contains ONLY what we explicitly write into it
// — nothing else the app renders can ever appear on paper, and there is no
// shared DOM/id to collide on.
// ─────────────────────────────────────────────────────────────────────────────
function escapeHtml(s) {
  return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]))
}

function rowHtml(label, value, cls = '') {
  return `<div class="row ${cls}"><span class="label">${escapeHtml(label)}</span><span class="value">${escapeHtml(value)}</span></div>`
}

// width 72mm with asymmetric padding (0 3mm 0 2mm) — the printable area
// measured slightly narrower on the right than the left on the target
// printer, so the extra 1mm on the right keeps the price column from
// clipping without shifting the left edge.
const PRINT_IFRAME_STYLE = `
  @page { size: 80mm auto; margin: 0; }
  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }
  body {
    width: 72mm;
    max-width: 100%;
    padding: 0 3mm 0 2mm;
    font-family: 'Inter', 'Noto Sans Khmer', Arial, sans-serif;
    font-size: 12px;
    font-weight: 500;
    color: #000;
  }
  .center { text-align: center; }
  .name { font-size: 14px; font-weight: 700; }
  .muted { font-size: 11px; }
  .title { font-size: 13px; font-weight: 700; margin-top: 4px; }
  .subtitle { font-size: 11px; font-weight: 700; }
  hr { border: none; border-top: 1px dashed #000; margin: 6px 0; width: 100%; }
  .row { display: flex; justify-content: space-between; align-items: baseline; gap: 4px; width: 100%; max-width: 100%; margin-bottom: 3px; }
  .row .label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; font-weight: 600; }
  .row .value { white-space: nowrap; flex-shrink: 0; font-weight: 600; font-variant-numeric: tabular-nums; }
  .row.total .label, .row.total .value { font-weight: 700; font-size: 16px; }
  .item { width: 100%; max-width: 100%; margin-bottom: 6px; }
  .item-note { font-size: 10px; margin-top: 1px; }
  .queue-number { font-size: 40px; font-weight: 700; line-height: 1.1; margin-top: 4px; font-variant-numeric: tabular-nums; }
  .queue-label { font-size: 11px; font-weight: 600; margin-bottom: 4px; }

  /* Receipt/bill item row only (kitchen ticket keeps .item/.item-note
     above, untouched) — 3-column grid so the name can wrap onto a second
     line (holding the options underneath it) without ever pushing under
     the price/qty columns, which stay fixed-width via "auto". */
  .item-grid { display: grid; grid-template-columns: 1fr auto auto; gap: 8px; width: 100%; max-width: 100%; margin-bottom: 6px; align-items: start; }
  .item-name { min-width: 0; font-weight: 600; }
  .item-price, .item-qty { white-space: nowrap; font-weight: 600; font-variant-numeric: tabular-nums; }
  .receipt-item-note { font-size: 11px; font-weight: 500; color: #000; margin-top: 1px; padding-left: 12px; white-space: normal; }

  /* Receipt/bill queue number — smaller than the kitchen ticket's; the
     ticket keeps .queue-number/.queue-label above, unchanged. */
  .receipt-queue-number { font-size: 28px; font-weight: 600; color: #000; line-height: 1.1; margin: 6px 0 2px; font-variant-numeric: tabular-nums; }
  .receipt-queue-label { font-size: 11px; font-weight: 500; color: #000; }
`

// Mirrors PosReceiptContent.vue's template 1:1 (same i18n keys, same
// bilingual payment-method labels, same mode-driven BILL/NOT PAID vs
// RECEIPT/PAID banner) — built as a plain HTML string instead of Vue DOM
// since the iframe is a brand-new document with no access to the parent
// page's component tree.
function buildReceiptHtml(r, mode) {
  const authStore = useAuthStore()
  const money = v => (authStore.currency === 'KHR' ? formatKHR(v) : formatCurrency(v))
  const t = (key, params) => i18n.global.t(key, params)

  const { rateDisplay, otherCurrency, otherCurrencyLabel, changeInKhr } = buildCurrencyFigures(r, authStore, money)

  let body = '<div class="center">'
  if (r.branch_name) body += `<div class="name">${escapeHtml(r.branch_name)}</div>`
  if (r.branch_address) body += `<div class="muted">${escapeHtml(r.branch_address)}</div>`
  if (r.branch_phone) body += `<div class="muted">${escapeHtml(r.branch_phone)}</div>`
  body += '</div>'

  if (mode === 'bill') {
    body += '<div class="center"><div class="title">BILL / វិក្កយបត្រ</div><div class="subtitle">NOT PAID / មិនទាន់បង់</div></div>'
  } else if (mode === 'receipt') {
    body += '<div class="center"><div class="title">RECEIPT / បង្កាន់ដៃ</div><div class="subtitle">PAID / បានបង់</div></div>'
  }

  body += '<hr>'
  body += rowHtml('Order # / លេខបញ្ជាទិញ', r.order_number ?? '-')
  if (r.branch_name) body += rowHtml('Branch / សាខា', r.branch_name)
  if (r.order_type && authStore.posSettings?.show_order_type) {
    body += rowHtml(t('pos.receipt.order_type'), t(`pos.cart.order_type.${r.order_type}`))
  }
  if (r.table_number) body += rowHtml('Table / តុ', r.table_number)
  if (r.customer_name) body += rowHtml('Customer / អតិថិជន', r.customer_name)
  if (r.cashier && authStore.posSettings?.show_cashier_name) {
    body += rowHtml('Cashier / អ្នកគិតលុយ', r.cashier)
  }
  body += rowHtml('Date / កាលបរិច្ឆេទ', r.date)
  body += '<hr>'

  for (const item of r.items ?? []) {
    const optionsLine = formatItemOptions(item, { style: 'receipt', money })
    body += '<div class="item-grid">'
    body += `<div class="item-name">${escapeHtml(item.name)}`
    if (optionsLine) body += `<div class="receipt-item-note">${escapeHtml(optionsLine)}</div>`
    if (item.note) body += `<div class="receipt-item-note">${escapeHtml(`Note: ${item.note}`)}</div>`
    body += '</div>'
    body += `<div class="item-price">${escapeHtml(money(item.total_price))}</div>`
    body += `<div class="item-qty">${escapeHtml(String(item.qty))}</div>`
    body += '</div>'
  }

  body += '<hr>'
  body += rowHtml('Subtotal / សរុបរង', money(r.subtotal))
  if (r.discount) body += rowHtml('Discount / បញ្ចុះតម្លៃ', `-${money(r.discount)}`)
  if (r.tax) body += rowHtml('Tax / ពន្ធ', money(r.tax))
  if (r.service_charge) body += rowHtml('Service Charge / ថ្លៃសេវា', money(r.service_charge))
  body += rowHtml('Total / សរុប', money(r.total), 'total')
  body += rowHtml(otherCurrencyLabel, otherCurrency(r.total), 'muted')
  body += rowHtml('Exchange Rate / អត្រាប្តូរប្រាក់', `$1 = ${rateDisplay} ៛`, 'muted')

  if (r.payment_method === 'pay_later') {
    body += `<hr><div class="muted">${escapeHtml('Not Paid Yet / មិនទាន់បង់ប្រាក់')}</div>`
  } else if (r.payment_method === 'cash') {
    body += '<hr>'
    body += rowHtml('Cash / សាច់ប្រាក់', money(r.total))
    body += rowHtml('Received / ទទួលបាន', formatReceivedAmounts(r.received_amounts))
    body += rowHtml('Change / ប្រាក់អាប់', changeInKhr(r.change_given))
  } else if (r.payment_method === 'qr_code' || r.payment_method === 'qr') {
    body += '<hr>'
    body += rowHtml('Paid by QR / បង់តាម QR', money(r.total))
    if (r.reference) body += rowHtml('Ref / លេខយោង', r.reference)
  } else if (r.payment_method === 'card') {
    body += '<hr>'
    body += rowHtml('Card / កាត', money(r.total))
    if (r.reference) body += rowHtml('Approval / លេខអនុម័ត', r.reference)
  } else if (r.payment_method) {
    body += '<hr>'
    body += rowHtml(t('pos.receipt.payment_method'), String(r.payment_method).toUpperCase())
  }

  if (r.loyalty_stamps_earned != null) {
    body += '<hr>'
    body += rowHtml(t('pos.receipt.stamps_earned'), `+${r.loyalty_stamps_earned}`)
    if (r.loyalty_new_balance != null) body += rowHtml(t('pos.receipt.new_balance'), String(r.loyalty_new_balance))
  }

  if (r.queue_number_display && authStore.posSettings?.show_queue_number) {
    body += '<hr>'
    body += `<div class="center"><div class="receipt-queue-number">${escapeHtml(r.queue_number_display)}</div><div class="receipt-queue-label">លេខរងចាំ / Ticket No.</div></div>`
  }

  return `<!doctype html><html><head><meta charset="utf-8">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Khmer:wght@400;500;600;700&display=swap">
<style>${PRINT_IFRAME_STYLE}</style>
</head><body>${body}</body></html>`
}

// Builds the receipt HTML, injects it into a hidden iframe, waits for
// fonts/images, prints, then removes the iframe. `mode` is 'bill' or
// 'receipt' — same meaning as PosReceiptContent.vue's prop.
export async function printReceiptBrowser(receipt, mode) {
  if (!receipt) return false

  const iframe = document.createElement('iframe')
  iframe.style.position = 'fixed'
  iframe.style.right = '0'
  iframe.style.bottom = '0'
  iframe.style.width = '0'
  iframe.style.height = '0'
  iframe.style.border = '0'
  document.body.appendChild(iframe)

  const doc = iframe.contentDocument
  doc.open()
  doc.write(buildReceiptHtml(receipt, mode))
  doc.close()

  await new Promise(resolve => {
    if (doc.readyState === 'complete') resolve()
    else iframe.addEventListener('load', resolve, { once: true })
  })

  try {
    if (doc.fonts?.ready) await doc.fonts.ready
  } catch (_) {
    // Font-loading failure shouldn't block printing — worst case the
    // fallback Arial/sans-serif in PRINT_IFRAME_STYLE renders instead.
  }

  const images = [...doc.images]
  if (images.length) {
    await Promise.all(images.map(img => (img.complete
      ? Promise.resolve()
      : new Promise(resolve => {
        img.addEventListener('load', resolve, { once: true })
        img.addEventListener('error', resolve, { once: true })
      }))))
  }

  iframe.contentWindow.focus()
  iframe.contentWindow.print()

  // Removed on a delay rather than immediately — some browsers tear down
  // an iframe's print job if it's detached from the document too soon
  // after calling print().
  setTimeout(() => iframe.remove(), 1000)
  return true
}

// ─────────────────────────────────────────────────────────────────────────────
// Kitchen/barista ticket — items + customizations only, no prices, no
// payment/loyalty section, no "Thank you" footer (not customer-facing).
// Consumes CoffeePOSorderController::buildOrderTicket()'s payload shape:
// { order_number, queue_number_display, order_type, table_number, cashier,
//   time, date, notes, items: [{ name, quantity, customizations, note }] }.
// Shares the same low-level canvas/ESC-POS helpers as the receipt above.
// ─────────────────────────────────────────────────────────────────────────────
function buildTicketBytes(tk, role = 'kitchen') {
  const bytes = []
  const b = arr => bytes.push(...arr)
  const t = str => {
    for (let i = 0; i < str.length; i++) bytes.push(str.charCodeAt(i) & 0xff)
  }
  const img = (text, opts = {}) => b(textToEscPosImage(text, opts))

  const E = 0x1b
  const G = 0x1d

  b([E, 0x40]) // INIT
  b([E, 0x61, 0x01]) // center
  img(TICKET_ROLE_TITLE[role] ?? TICKET_ROLE_TITLE.kitchen, { bold: true, fontSize: 30, align: 'center' })
  t(dLine())

  if (tk.queue_number_display) {
    img(tk.queue_number_display, { bold: true, fontSize: 60, align: 'center' })
    img('លេខរងចាំ / Ticket No.', { fontSize: 18, align: 'center' })
    t(dLine())
  }

  b([E, 0x61, 0x00]) // left
  const infoRows = [
    { label: 'Order #:', value: tk.order_number ?? '-' },
    { label: 'Date:', value: `${tk.date ?? ''} ${tk.time ?? ''}`.trim() }
  ]
  if (tk.order_type) infoRows.push({ label: 'Type:', value: ORDER_TYPE_LABEL[tk.order_type] ?? tk.order_type })
  if (tk.table_number) infoRows.push({ label: 'Table:', value: String(tk.table_number) })
  b(buildHeaderInfoImage(infoRows))
  t(line())

  for (const item of tk.items ?? []) {
    img(`${item.quantity} x ${item.name}`, { bold: true, fontSize: 26 })
    const custLine = formatItemOptions(item)
    if (custLine) img('  ' + custLine, { fontSize: 18 })
    if (item.note) img('  Note: ' + item.note, { fontSize: 18 })
    t(line())
  }

  if (tk.notes) {
    img('Order note: ' + tk.notes, { fontSize: 20 })
    t(line())
  }

  t('\n\n\n')
  b([G, 0x56, 0x41, 0x05]) // cut
  return new Uint8Array(bytes)
}

function buildTicketPng(tk, role = 'kitchen') {
  const measure = document.createElement('canvas').getContext('2d')
  const ops = []

  const addCentered = (text, { bold = false, fontSize = 20 } = {}) => {
    if (!text) return
    const lines = wrapLines(measure, text, fontSize, bold)
    const lineH = fontSize + 10
    ops.push({
      height: lines.length * lineH,
      draw: (ctx, y) => {
        ctx.font = `${bold ? 'bold ' : ''}${fontSize}px ${FONT_STACK}`
        ctx.textAlign = 'center'
        ctx.textBaseline = 'top'
        lines.forEach((ln, i) => ctx.fillText(ln, PAPER_WIDTH_PX / 2, y + i * lineH + 2))
      }
    })
  }

  const addLeft = (text, { fontSize = 20, bold = false } = {}) => {
    if (!text) return
    const lineH = fontSize + 10
    ops.push({
      height: lineH,
      draw: (ctx, y) => {
        ctx.font = `${bold ? 'bold ' : ''}${fontSize}px ${FONT_STACK}`
        ctx.textAlign = 'left'
        ctx.textBaseline = 'top'
        ctx.fillText(text, 4, y + 2)
      }
    })
  }

  const addRow = (label, value, { fontSize = 20, marginTop = 8 } = {}) => {
    const lineH = fontSize + marginTop + 10
    ops.push({
      height: lineH,
      draw: (ctx, y) => {
        ctx.font = `${fontSize}px ${FONT_STACK}`
        ctx.textBaseline = 'bottom'
        const drawY = y + lineH - 5
        ctx.textAlign = 'left'
        ctx.fillText(label, 4, drawY)
        ctx.textAlign = 'right'
        ctx.fillText(value, PAPER_WIDTH_PX - 4, drawY)
      }
    })
  }

  const addDivider = () => {
    const h = 16
    ops.push({
      height: h,
      draw: (ctx, y) => {
        ctx.fillStyle = '#000'
        ctx.fillRect(4, y + 7, PAPER_WIDTH_PX - 8, 2)
      }
    })
  }

  addCentered(TICKET_ROLE_TITLE[role] ?? TICKET_ROLE_TITLE.kitchen, { bold: true, fontSize: 30 })
  addDivider()
  if (tk.queue_number_display) {
    addCentered(tk.queue_number_display, { bold: true, fontSize: 60 })
    addCentered('លេខរងចាំ / Ticket No.', { fontSize: 18 })
    addDivider()
  }
  addRow('Order #:', tk.order_number ?? '-')
  addRow('Date:', `${tk.date ?? ''} ${tk.time ?? ''}`.trim())
  if (tk.order_type) addRow('Type:', ORDER_TYPE_LABEL[tk.order_type] ?? tk.order_type)
  if (tk.table_number) addRow('Table:', String(tk.table_number))
  addDivider()

  for (const item of tk.items ?? []) {
    addLeft(`${item.quantity} x ${item.name}`, { bold: true, fontSize: 26 })
    const custLine = formatItemOptions(item)
    if (custLine) addLeft('  ' + custLine, { fontSize: 18 })
    if (item.note) addLeft('  Note: ' + item.note, { fontSize: 18 })
    addDivider()
  }

  if (tk.notes) {
    addLeft('Order note: ' + tk.notes, { fontSize: 20 })
    addDivider()
  }

  const PAD = 20
  const totalHeight = PAD * 2 + ops.reduce((sum, op) => sum + op.height, 0)
  const canvas = document.createElement('canvas')
  canvas.width = PAPER_WIDTH_PX
  canvas.height = Math.max(1, totalHeight)
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, canvas.width, canvas.height)
  ctx.fillStyle = '#000'
  let y = PAD
  for (const op of ops) {
    op.draw(ctx, y)
    y += op.height
  }
  return canvas.toDataURL('image/png').split(',')[1]
}

function buildTicketHtml(tk, role = 'kitchen') {
  let body = `<div class="center"><div class="title">${escapeHtml(TICKET_ROLE_TITLE[role] ?? TICKET_ROLE_TITLE.kitchen)}</div></div><hr>`
  if (tk.queue_number_display) {
    body += `<div class="center"><div class="queue-number">${escapeHtml(tk.queue_number_display)}</div><div class="queue-label">លេខរងចាំ / Ticket No.</div></div><hr>`
  }
  body += rowHtml('Order #:', tk.order_number ?? '-')
  body += rowHtml('Date:', `${tk.date ?? ''} ${tk.time ?? ''}`.trim())
  if (tk.order_type) body += rowHtml('Type:', ORDER_TYPE_LABEL[tk.order_type] ?? tk.order_type)
  if (tk.table_number) body += rowHtml('Table:', tk.table_number)
  body += '<hr>'

  for (const item of tk.items ?? []) {
    body += '<div class="item">'
    body += `<div class="name">${item.quantity} × ${escapeHtml(item.name)}</div>`
    const custLine = formatItemOptions(item)
    if (custLine) body += `<div class="item-note muted">${escapeHtml(custLine)}</div>`
    if (item.note) body += `<div class="item-note muted">Note: ${escapeHtml(item.note)}</div>`
    body += '</div>'
  }

  if (tk.notes) {
    body += `<hr><div class="muted">Order note: ${escapeHtml(tk.notes)}</div>`
  }

  return `<!doctype html><html><head><meta charset="utf-8">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Khmer:wght@400;500;600;700&display=swap">
<style>${PRINT_IFRAME_STYLE}</style>
</head><body>${body}</body></html>`
}

// Browser/iframe fallback for the kitchen ticket — mirrors
// printReceiptBrowser() exactly, just pointed at buildTicketHtml().
export async function printTicketBrowser(ticket, role = 'kitchen') {
  if (!ticket) return false

  const iframe = document.createElement('iframe')
  iframe.style.position = 'fixed'
  iframe.style.right = '0'
  iframe.style.bottom = '0'
  iframe.style.width = '0'
  iframe.style.height = '0'
  iframe.style.border = '0'
  document.body.appendChild(iframe)

  const doc = iframe.contentDocument
  doc.open()
  doc.write(buildTicketHtml(ticket, role))
  doc.close()

  await new Promise(resolve => {
    if (doc.readyState === 'complete') resolve()
    else iframe.addEventListener('load', resolve, { once: true })
  })

  try {
    if (doc.fonts?.ready) await doc.fonts.ready
  } catch (_) {
    // Font-loading failure shouldn't block printing.
  }

  iframe.contentWindow.focus()
  iframe.contentWindow.print()
  setTimeout(() => iframe.remove(), 1000)
  return true
}

// ─────────────────────────────────────────────────────────────────────────────
// Cup labels (stickers) — Settings > Printing's "Cup labels" role.
// Browser print only, no WebUSB/QZ path: those two transports both speak
// ESC/POS raster commands to a receipt-style printer, but a real label
// printer uses a different protocol (TSPL/ZPL) — that's real future work
// (see Settings > Printing's "Network printer — coming soon" note), not
// something this raster pipeline can honestly support today.
// ─────────────────────────────────────────────────────────────────────────────
const LABEL_DIMENSIONS = {
  '40x30': { w: 40, h: 30 },
  '50x30': { w: 50, h: 30 },
  '58x40': { w: 58, h: 40 }
}

// Consumes the same order_ticket shape as the kitchen/bar ticket
// (tk.items[].{name, quantity, customizations, note}) plus tk.branch_name —
// one label PER PHYSICAL CUP (quantity 2 -> 2 labels, "1/2"/"2/2"), using
// the same shared option formatter (bare values, " • ") as the receipt.
function buildLabelHtml(tk, labelSize = '40x30') {
  const { w, h } = LABEL_DIMENSIONS[labelSize] ?? LABEL_DIMENSIONS['40x30']

  const labels = []
  for (const item of tk.items ?? []) {
    const qty = Math.max(1, Number(item.quantity) || 1)
    const optionsLine = formatItemOptions(item, { style: 'receipt' })
    for (let i = 1; i <= qty; i++) labels.push({ item, index: i, total: qty, optionsLine })
  }

  const body = labels
    .map(({ item, index, total, optionsLine }, i) => {
      const pageBreak = i < labels.length - 1 ? ' style="page-break-after: always"' : ''
      return `<div class="label-page"${pageBreak}>
        ${tk.branch_name ? `<div class="label-shop">${escapeHtml(tk.branch_name)}</div>` : ''}
        <div class="label-ticket">${escapeHtml(tk.queue_number_display ?? tk.order_number ?? '')}</div>
        <div class="label-item">${escapeHtml(item.name)}</div>
        ${optionsLine ? `<div class="label-options">${escapeHtml(optionsLine)}</div>` : ''}
        ${item.note ? `<div class="label-note">Note: ${escapeHtml(item.note)}</div>` : ''}
        <div class="label-footer"><span>${index}/${total}</span><span>${escapeHtml(tk.time ?? '')}</span></div>
      </div>`
    })
    .join('')

  return `<!doctype html><html><head><meta charset="utf-8">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Khmer:wght@400;500;600;700&display=swap">
<style>
  @page { size: ${w}mm ${h}mm; margin: 0; }
  * { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; }
  body { font-family: 'Inter', 'Noto Sans Khmer', Arial, sans-serif; color: #000; }
  .label-page {
    width: ${w}mm;
    height: ${h}mm;
    padding: 1.5mm 2mm;
    display: flex;
    flex-direction: column;
    overflow: hidden;
  }
  .label-shop { font-size: 9px; font-weight: 500; }
  .label-ticket { font-size: 10px; font-weight: 600; margin-bottom: 1px; }
  .label-item { font-size: 11px; font-weight: 700; line-height: 1.2; }
  .label-options { font-size: 9px; font-weight: 500; margin-top: 1px; white-space: normal; }
  .label-note { font-size: 9px; font-weight: 500; margin-top: 1px; }
  .label-footer {
    margin-top: auto;
    display: flex;
    justify-content: space-between;
    font-size: 9px;
    font-weight: 600;
  }
</style>
</head><body>${body}</body></html>`
}

// Same hidden-iframe mechanics as printReceiptBrowser()/printTicketBrowser().
export async function printLabelBrowser(ticket, labelSize = '40x30') {
  if (!ticket) return false

  const iframe = document.createElement('iframe')
  iframe.style.position = 'fixed'
  iframe.style.right = '0'
  iframe.style.bottom = '0'
  iframe.style.width = '0'
  iframe.style.height = '0'
  iframe.style.border = '0'
  document.body.appendChild(iframe)

  const doc = iframe.contentDocument
  doc.open()
  doc.write(buildLabelHtml(ticket, labelSize))
  doc.close()

  await new Promise(resolve => {
    if (doc.readyState === 'complete') resolve()
    else iframe.addEventListener('load', resolve, { once: true })
  })

  try {
    if (doc.fonts?.ready) await doc.fonts.ready
  } catch (_) {
    // Font-loading failure shouldn't block printing.
  }

  iframe.contentWindow.focus()
  iframe.contentWindow.print()
  setTimeout(() => iframe.remove(), 1000)
  return true
}

// ─────────────────────────────────────────────────────────────────────────────
// Composable
// ─────────────────────────────────────────────────────────────────────────────
export function useReceipt() {
  const authStore = useAuthStore()
  const money = v => (authStore.currency === 'KHR' ? formatKHR(v) : formatCurrency(v))

  const printing = ref(false)
  const error = ref(null)
  const printMethod = ref(null)

  const usbDevice = ref(null)
  const usbConnected = ref(false)
  const usbSupported = 'usb' in navigator

  // ── Connect USB (desktop Chrome/Edge over a cable, or Android) ───────────
  async function connectUsb() {
    error.value = null
    try {
      const dev = await navigator.usb.requestDevice({ filters: [] })
      await dev.open()
      if (dev.configuration === null) await dev.selectConfiguration(1)

      const found = findBulkOutEndpoint(dev)
      if (!found) throw new Error('No bulk-out USB endpoint found. Make sure printer is selected.')

      await dev.claimInterface(found.interfaceNumber)
      usbDevice.value = { dev, ...found }
      usbConnected.value = true
      printMethod.value = 'usb'
      return true
    } catch (e) {
      error.value = e.message
      usbConnected.value = false
      return false
    }
  }

  // ── Disconnect USB ────────────────────────────────────────────────────────
  async function disconnectUsb() {
    if (usbDevice.value) {
      try {
        await usbDevice.value.dev.releaseInterface(usbDevice.value.interfaceNumber)
        await usbDevice.value.dev.close()
      } catch (_) {}
      usbDevice.value = null
      usbConnected.value = false
    }
  }

  // ── Print via WebUSB ──────────────────────────────────────────────────────
  async function printUsb(receipt, _retry = false) {
    if (!usbConnected.value || !usbDevice.value) {
      const reconnected = await autoConnectUsb({ usbDevice, usbConnected, printMethod })
      if (!reconnected) {
        error.value = 'not_connected'
        return false
      }
    }
    await ensureFontsLoaded()
    const bytes = buildBytes(receipt, money)
    const CHUNK = 64
    try {
      for (let i = 0; i < bytes.length; i += CHUNK) {
        await usbDevice.value.dev.transferOut(usbDevice.value.endpoint.endpointNumber, bytes.slice(i, i + CHUNK))
      }
      return true
    } catch (e) {
      usbConnected.value = false
      usbDevice.value = null
      if (!_retry) {
        console.warn('[useReceipt] USB error, retrying once...', e.message)
        await new Promise(r => setTimeout(r, 600))
        return printUsb(receipt, true)
      }
      error.value = 'disconnected'
      return false
    }
  }

  // ── Print via QZ Tray ─────────────────────────────────────────────────────
  // See buildReceiptPng() for why the whole receipt goes through as one
  // image instead of QZ's generic raw/base64 byte stream (which the
  // Windows print spooler mangles, not just the Khmer portions of it).
  async function printQz(receipt, printerName) {
    const qz = await getQz()
    if (!qz) throw new Error('QZ Tray not loaded. Make sure qz-tray is installed.')
    if (!qz.websocket.isActive()) await qz.websocket.connect()
    const printer = await qz.printers.find(printerName)
    const config = qz.configs.create(printer)
    await ensureFontsLoaded()
    const png = buildReceiptPng(receipt, money)
    await qz.print(config, [
      { type: 'raw', format: 'command', data: '\x1B\x40' }, // ESC @ — reset
      {
        type: 'raw',
        format: 'image',
        flavor: 'base64',
        data: png,
        options: { language: 'ESCPOS', dotDensity: 'double' }
      },
      { type: 'raw', format: 'command', data: '\x1B\x64\x05\x1D\x56\x00' } // feed 5 + full cut
    ])
    return true
  }

  // ── Print kitchen ticket via WebUSB ───────────────────────────────────────
  async function printUsbTicket(ticket, role = 'kitchen', _retry = false) {
    if (!usbConnected.value || !usbDevice.value) {
      const reconnected = await autoConnectUsb({ usbDevice, usbConnected, printMethod })
      if (!reconnected) {
        error.value = 'not_connected'
        return false
      }
    }
    await ensureFontsLoaded()
    const bytes = buildTicketBytes(ticket, role)
    const CHUNK = 64
    try {
      for (let i = 0; i < bytes.length; i += CHUNK) {
        await usbDevice.value.dev.transferOut(usbDevice.value.endpoint.endpointNumber, bytes.slice(i, i + CHUNK))
      }
      return true
    } catch (e) {
      usbConnected.value = false
      usbDevice.value = null
      if (!_retry) {
        console.warn('[useReceipt] USB error (ticket), retrying once...', e.message)
        await new Promise(r => setTimeout(r, 600))
        return printUsbTicket(ticket, role, true)
      }
      error.value = 'disconnected'
      return false
    }
  }

  // ── Print kitchen/bar ticket via QZ Tray ───────────────────────────────────
  async function printQzTicket(ticket, printerName, role = 'kitchen') {
    const qz = await getQz()
    if (!qz) throw new Error('QZ Tray not loaded. Make sure qz-tray is installed.')
    if (!qz.websocket.isActive()) await qz.websocket.connect()
    const printer = await qz.printers.find(printerName)
    const config = qz.configs.create(printer)
    await ensureFontsLoaded()
    const png = buildTicketPng(ticket, role)
    await qz.print(config, [
      { type: 'raw', format: 'command', data: '\x1B\x40' },
      {
        type: 'raw',
        format: 'image',
        flavor: 'base64',
        data: png,
        options: { language: 'ESCPOS', dotDensity: 'double' }
      },
      { type: 'raw', format: 'command', data: '\x1B\x64\x05\x1D\x56\x00' }
    ])
    return true
  }

  // ── Kick the cash drawer via WebUSB ───────────────────────────────────────
  // Same reconnect/retry shape as printUsb()/printUsbTicket() — the drawer
  // kick is 5 bytes, well under the 64-byte chunk size, but the chunking
  // loop is kept anyway so this stays correct if the command ever grows.
  async function printUsbDrawerKick(_retry = false) {
    if (!usbConnected.value || !usbDevice.value) {
      const reconnected = await autoConnectUsb({ usbDevice, usbConnected, printMethod })
      if (!reconnected) return false
    }
    const bytes = new Uint8Array(DRAWER_KICK_BYTES)
    const CHUNK = 64
    try {
      for (let i = 0; i < bytes.length; i += CHUNK) {
        await usbDevice.value.dev.transferOut(usbDevice.value.endpoint.endpointNumber, bytes.slice(i, i + CHUNK))
      }
      return true
    } catch (e) {
      usbConnected.value = false
      usbDevice.value = null
      if (!_retry) {
        console.warn('[useReceipt] USB error (drawer kick), retrying once...', e.message)
        await new Promise(r => setTimeout(r, 600))
        return printUsbDrawerKick(true)
      }
      return false
    }
  }

  // ── Kick the cash drawer via QZ Tray ──────────────────────────────────────
  // Sent as a genuine raw ESC/POS command (not rendered as an image like the
  // receipt/ticket content) — QZ Tray's raw 'command' format passes the
  // string's bytes straight through to the printer.
  async function printQzDrawerKick(printerName) {
    const qz = await getQz()
    if (!qz) throw new Error('QZ Tray not loaded. Make sure qz-tray is installed.')
    if (!qz.websocket.isActive()) await qz.websocket.connect()
    const printer = await qz.printers.find(printerName)
    const config = qz.configs.create(printer)
    await qz.print(config, [{ type: 'raw', format: 'command', data: DRAWER_KICK_COMMAND }])
    return true
  }

  // ── Auto-detect and kick the cash drawer ──────────────────────────────────
  // Same USB→QZ auto-detect as print()/printTicket(), but deliberately kept
  // separate from `printing`/`error` state — this is a fire-and-forget
  // hardware side-effect alongside a cash payment, not a document print the
  // UI needs to react to. Never throws: returns false (no drawer kicked)
  // whenever no transport is available, rather than surfacing an error the
  // caller would have to handle — per the "handle devices without cash
  // drawer support gracefully" requirement.
  async function openDrawer(printerName) {
    try {
      if (usbSupported && (await printUsbDrawerKick())) return true
      if (isAndroid() || !printerName) return false
      return await printQzDrawerKick(printerName)
    } catch (e) {
      console.warn('[useReceipt] openDrawer failed:', e.message)
      return false
    }
  }

  // ── Auto-detect and print a kitchen/barista ticket ────────────────────────
  // Same USB→QZ auto-detect as print(), kept separate since a ticket (no
  // prices/payment) is a different document from the customer receipt.
  const printTicket = async (ticket, printerName, role = 'kitchen') => {
    if (!ticket) {
      error.value = 'No ticket data'
      return false
    }
    printing.value = true
    error.value = null
    try {
      if (usbSupported) {
        printMethod.value = 'usb'
        if (await printUsbTicket(ticket, role)) return true
        error.value = null
      }
      if (isAndroid()) {
        error.value = 'not_connected'
        return false
      }
      if (!printerName) {
        error.value = 'no_printer_configured'
        return false
      }
      printMethod.value = 'qz'
      return await printQzTicket(ticket, printerName, role)
    } catch (e) {
      error.value = e.message ?? 'Print failed'
      console.error('[useReceipt]', e)
      return false
    } finally {
      printing.value = false
    }
  }

  // ── Diagnostic: isolate raw-command text vs. image rendering through QZ ──
  // Prints: reset, plain ASCII "Hello" as raw command text, one Khmer line
  // as an image, cut. If "Hello" still comes out garbled, the problem is in
  // QZ/printer/driver configuration, not in how this app builds the job —
  // useful to know before assuming buildReceiptPng() needs more work.
  async function testPrintQz(printerName) {
    const qz = await getQz()
    if (!qz) throw new Error('QZ Tray not loaded. Make sure qz-tray is installed.')
    if (!qz.websocket.isActive()) await qz.websocket.connect()
    const printer = await qz.printers.find(printerName)
    const config = qz.configs.create(printer)
    const khmerPng = buildTestKhmerPng('សួស្ដី! តេស្តបោះពុម្ព')
    await qz.print(config, [
      { type: 'raw', format: 'command', data: '\x1B\x40' },
      { type: 'raw', format: 'command', data: 'Hello\n\n' },
      {
        type: 'raw',
        format: 'image',
        flavor: 'base64',
        data: khmerPng,
        options: { language: 'ESCPOS', dotDensity: 'double' }
      },
      { type: 'raw', format: 'command', data: '\x1B\x64\x05\x1D\x56\x00' }
    ])
    return true
  }

  // ── Check connectivity without printing anything ─────────────────────────
  // USB is checked first wherever the browser supports it at all (desktop
  // Chrome/Edge with the printer on a cable, or Android) — is a device
  // already paired, or can we silently reconnect to one that was, with no
  // permission prompt? Falls back to QZ Tray only on platforms with no
  // WebUSB (desktop Safari/Firefox) or once a cable isn't actually
  // connected/paired. Used by the Settings > Printer tab's status
  // indicator.
  async function checkConnection(printerName) {
    if (usbSupported) {
      if (usbConnected.value) return { connected: true, method: 'usb' }
      const reconnected = await autoConnectUsb({ usbDevice, usbConnected, printMethod })
      if (reconnected) return { connected: true, method: 'usb' }
    }
    if (isAndroid()) {
      // No QZ Tray equivalent on Android — USB is the only path, and it
      // already failed above.
      return { connected: false, method: 'usb', reason: 'not_connected' }
    }
    if (!printerName) {
      return { connected: false, method: 'qz', reason: 'no_printer_configured' }
    }
    try {
      const qz = await getQz()
      if (!qz) return { connected: false, method: 'qz', reason: 'qz_not_loaded' }
      if (!qz.websocket.isActive()) await qz.websocket.connect()
      await qz.printers.find(printerName)
      return { connected: true, method: 'qz' }
    } catch (e) {
      return { connected: false, method: 'qz', reason: e.message }
    }
  }

  // ── Auto-detect and print ─────────────────────────────────────────────────
  // printerName: the branch's configured printer (branch.printer_name) —
  // only used for the QZ Tray fallback. A directly cabled/paired USB
  // printer is always tried first wherever the browser supports WebUSB at
  // all (desktop Chrome/Edge or Android) — printerName is irrelevant then.
  // QZ Tray only comes into play if no USB device is connected/reconnectable,
  // which is always true on Android (no QZ Tray equivalent there) and
  // optional on desktop.
  const print = async (receipt, printerName) => {
    if (!receipt) {
      error.value = 'No receipt data'
      return false
    }
    printing.value = true
    error.value = null
    try {
      if (usbSupported) {
        printMethod.value = 'usb'
        if (await printUsb(receipt)) return true
        // Clear the USB-attempt's error before falling through to QZ so a
        // genuine QZ failure isn't masked by the stale "not_connected".
        error.value = null
      }
      if (isAndroid()) {
        error.value = 'not_connected'
        return false
      }
      if (!printerName) {
        error.value = 'no_printer_configured'
        return false
      }
      printMethod.value = 'qz'
      return await printQz(receipt, printerName)
    } catch (e) {
      error.value = e.message ?? 'Print failed'
      console.error('[useReceipt]', e)
      return false
    } finally {
      printing.value = false
    }
  }

  return {
    printing,
    error,
    printMethod,
    usbConnected,
    usbSupported,
    print,
    printTicket,
    openDrawer,
    checkConnection,
    connectUsb,
    disconnectUsb,
    testPrintQz
  }
}
