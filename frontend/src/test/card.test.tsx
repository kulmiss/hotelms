import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { Card } from '@/components/ui/Card'

describe('Card that scrolls sideways', () => {
  it('can be reached with the keyboard only while its content is too wide', () => {
    const { rerender } = render(<Card className="overflow-x-auto p-0" data-testid="c"><table><tbody><tr><td>Wide</td></tr></tbody></table></Card>)
    const card = screen.getByTestId('c')
    expect(card).not.toHaveAttribute('tabindex') // fits: no extra tab stop
    Object.defineProperty(card, 'scrollWidth', { configurable: true, value: 900 })
    Object.defineProperty(card, 'clientWidth', { configurable: true, value: 300 })
    rerender(<Card className="overflow-x-auto p-0" data-testid="c"><table><tbody><tr><td>Wide</td><td>More</td></tr></tbody></table></Card>)
    return new Promise<void>((done) => setTimeout(() => { expect(card).toHaveAttribute('tabindex', '0'); done() }, 0))
  })

  it('leaves other cards alone', () => {
    render(<Card data-testid="c">Text</Card>)
    expect(screen.getByTestId('c')).not.toHaveAttribute('tabindex')
  })
})
