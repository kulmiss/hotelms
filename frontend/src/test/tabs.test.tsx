import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { TabPanel, Tabs } from '@/components/ui/Tabs'

const items = [
  { key: 'one', label: 'One' },
  { key: 'two', label: 'Two' },
]

// Screen readers (axe "aria-valid-attr-value"): a tab may only point at a panel that is on the page.
describe('tabs', () => {
  it('points the open tab at its panel when there is one', () => {
    render(
      <>
        <Tabs items={items} active="one" onChange={() => {}} label="Test" />
        <TabPanel id="one" active="one">
          First
        </TabPanel>
        <TabPanel id="two" active="one">
          Second
        </TabPanel>
      </>,
    )
    expect(screen.getByRole('tab', { name: 'One' })).toHaveAttribute('aria-controls', 'panel-one')
    expect(document.getElementById('panel-one')).not.toBeNull()
    expect(screen.getByRole('tab', { name: 'Two' })).not.toHaveAttribute('aria-controls')
  })

  it('points at nothing when the page shows its content without a panel', () => {
    render(<Tabs items={items} active="two" onChange={() => {}} label="Test" />)
    for (const tab of screen.getAllByRole('tab')) expect(tab).not.toHaveAttribute('aria-controls')
  })
})
