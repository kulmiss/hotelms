import { describe, expect, it } from 'vitest'
import { brandCss } from '@/lib/brand'
import { mixHex, readableOn } from '@/lib/color'

const contrast = (a: string, b: string) => {
  const l = (hex: string) => {
    const n = parseInt(hex.slice(1), 16)
    const [r, g, bl] = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map((v) => (v / 255 <= 0.03928 ? v / 255 / 12.92 : ((v / 255 + 0.055) / 1.055) ** 2.4))
    return 0.2126 * r + 0.7152 * g + 0.0722 * bl
  }
  const [x, y] = [l(a), l(b)].sort((p, q) => q - p)
  return (x + 0.05) / (y + 0.05)
}

describe('text on the brand colour at 70% (forecast heat map)', () => {
  it('is readable (4.5:1) for light, mid and dark brand colours', () => {
    for (const brand of ['#0f766e', '#1e3a8a', '#f59e0b', '#e11d48', '#111827', '#a3e635']) {
      const light = mixHex(brand, '#ffffff', 0.7)
      expect(contrast(readableOn(light), light), brand).toBeGreaterThanOrEqual(4.5)
    }
  })

  it('goes into the brand CSS for light and dark', () => {
    const css = brandCss('#0f766e')
    expect(css).toMatch(/:root\{[^}]*--on-accent-mid:#000000/) // teal at 70% on white: dark text (was white, 3.1:1)
    expect(css).toMatch(/\.dark\{[^}]*--on-accent-mid:#ffffff/) // on the dark card: white text (was near-black, 3.6:1)
  })
})
