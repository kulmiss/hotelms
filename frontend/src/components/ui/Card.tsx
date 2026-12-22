import { useEffect, useRef, useState, type HTMLAttributes, type RefObject } from 'react'
import { cn } from '@/lib/cn'

/**
 * True while the element is wider inside than it shows (it scrolls sideways). Such a box must be reachable
 * with the keyboard so it can be scrolled with the arrow keys (WCAG 2.1.1, axe scrollable-region-focusable).
 */
function useScrollsSideways(ref: RefObject<HTMLElement | null>, enabled: boolean): boolean {
  const [scrolls, setScrolls] = useState(false)
  useEffect(() => {
    const el = ref.current
    if (!enabled || !el) return
    const check = () => setScrolls(el.scrollWidth > el.clientWidth + 1)
    check()
    const resize = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(check)
    resize?.observe(el)
    // Rows arrive after loading: watch the content too.
    const changes = typeof MutationObserver === 'undefined' ? null : new MutationObserver(check)
    changes?.observe(el, { childList: true, subtree: true })
    return () => {
      resize?.disconnect()
      changes?.disconnect()
    }
  }, [ref, enabled])
  return enabled && scrolls
}

/** The template's card: rounded-xl, border, card colour, small shadow, 24px inside. */
export function Card({ className, tabIndex, ...props }: HTMLAttributes<HTMLDivElement>) {
  const ref = useRef<HTMLDivElement>(null)
  const scrolls = useScrollsSideways(ref, tabIndex === undefined && /\boverflow-x-auto\b/.test(className ?? ''))
  return <div ref={ref} data-slot="card" tabIndex={scrolls ? 0 : tabIndex} className={cn('panel p-6 text-text', className)} {...props} />
}
