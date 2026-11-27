export const HEX_COLOR_RE = /^#[0-9a-fA-F]{6}$/
export const SHORT_HEX_COLOR_RE = /^#[0-9a-fA-F]{3}$/

export function isValidHexColor(hex) {
  return typeof hex === 'string' && HEX_COLOR_RE.test(hex)
}

export function normalizeHexColor(value) {
  const raw = String(value ?? '').trim()
  if (HEX_COLOR_RE.test(raw)) return raw.toLowerCase()
  if (SHORT_HEX_COLOR_RE.test(raw)) {
    const [, r, g, b] = raw
    return `#${r}${r}${g}${g}${b}${b}`.toLowerCase()
  }
  return ''
}

export function hexToRgb(hex, fallback = '#6366f1') {
  const normalized = normalizeHexColor(hex) || normalizeHexColor(fallback) || '#6366f1'
  const clean = normalized.slice(1)
  return [
    parseInt(clean.slice(0, 2), 16) || 0,
    parseInt(clean.slice(2, 4), 16) || 0,
    parseInt(clean.slice(4, 6), 16) || 0
  ]
}

export function rgbToHex(rgb) {
  return `#${rgb
    .map((v) => Math.round(Math.max(0, Math.min(255, v))).toString(16).padStart(2, '0'))
    .join('')}`
}

export function mixRgbValues(base, tint, weight) {
  const w = Math.max(0, Math.min(1, weight))
  return [
    Math.round(base[0] * (1 - w) + tint[0] * w),
    Math.round(base[1] * (1 - w) + tint[1] * w),
    Math.round(base[2] * (1 - w) + tint[2] * w)
  ]
}

export function mixRgb(base, tint, weight) {
  return mixRgbValues(base, tint, weight).join(' ')
}

export function mixHex(hex, tint, weight) {
  const w = Math.max(0, Math.min(1, weight))
  const base = hexToRgb(hex)
  return rgbToHex([
    base[0] * (1 - w) + tint[0] * w,
    base[1] * (1 - w) + tint[1] * w,
    base[2] * (1 - w) + tint[2] * w
  ])
}

export function srgbToLinear(channel) {
  const v = channel / 255
  return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)
}

export function relativeLuminance(hex) {
  const [r, g, b] = hexToRgb(hex)
  return 0.2126 * srgbToLinear(r) + 0.7152 * srgbToLinear(g) + 0.0722 * srgbToLinear(b)
}

export function contrastRatio(lumA, lumB) {
  const lighter = Math.max(lumA, lumB)
  const darker = Math.min(lumA, lumB)
  return (lighter + 0.05) / (darker + 0.05)
}

export function luma(hex) {
  const [r, g, b] = hexToRgb(hex)
  return 0.2126 * r + 0.7152 * g + 0.0722 * b
}

export function prefersLightText(hex, minRatio = 3.2) {
  return contrastRatio(relativeLuminance(hex), 1.0) >= minRatio
}
