import { onlineManager, QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, renderHook, screen, waitFor } from '@testing-library/react'
import { createElement, type ReactNode } from 'react'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useLogin } from '@/lib/auth'
import { ApiError, post } from '@/lib/api'
import { startOfflineCopy, wipeOfflineCopy } from '@/lib/offline'
import { makeMe, mockApi } from './mockApi'
import { renderApp } from './renderApp'

afterEach(() => {
  vi.unstubAllGlobals()
  vi.useRealTimers()
  onlineManager.setOnline(true)
  localStorage.clear()
})

describe('offline mode', () => {
  it('refuses changes while offline, with a clear message', async () => {
    const fetchMock = mockApi({})
    vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false)
    await expect(post('/reservations', {})).rejects.toBeInstanceOf(ApiError)
    await expect(post('/reservations', {})).rejects.toMatchObject({ code: 'offline' })
    expect(fetchMock).not.toHaveBeenCalled()
    vi.restoreAllMocks()
  })

  it('keeps a read-only copy for the signed-in person and wipes it on sign-out', async () => {
    vi.useFakeTimers()
    const a = new QueryClient()
    startOfflineCopy(a)
    a.setQueryData(['me'], makeMe({ id: 7 }))
    a.setQueryData(['desk', 'today', 1], { arrivals: [{ code: 'BL-26-00001' }], departures: [], in_house: [] })
    a.setQueryData(['reservations', 'list', {}], { data: ['not kept'] })
    // setQueryData counts as fresh data; the copy is written a moment later.
    vi.advanceTimersByTime(1500)

    const saved = localStorage.getItem('hms_offline:7') ?? ''
    expect(saved).toContain('BL-26-00001')
    expect(saved).not.toContain('not kept')

    const b = new QueryClient()
    startOfflineCopy(b)
    expect(b.getQueryData(['desk', 'today', 1])).toMatchObject({ arrivals: [{ code: 'BL-26-00001' }] })
    // Online, "who am I" is always asked again (an old copy could be a finished support session).
    expect(b.getQueryData(['me'])).toBeUndefined()
    const offline = vi.spyOn(navigator, 'onLine', 'get').mockReturnValue(false)
    const c = new QueryClient()
    startOfflineCopy(c)
    expect(c.getQueryData(['me'])).toMatchObject({ user: { id: 7 } })
    offline.mockRestore()

    wipeOfflineCopy()
    expect(localStorage.getItem('hms_offline:7')).toBeNull()
  })

  it('forgets the last person on a new sign-in (their session ended without signing out)', async () => {
    mockApi({ 'GET /sanctum/csrf-cookie': { body: {} }, 'POST /auth/login': { body: { user: { id: 8 } } }, 'GET /me': { body: makeMe({ id: 8 }) } })
    localStorage.setItem('hms_offline:7', '[{"key":["desk","board"],"data":{"x":1},"at":1}]')
    localStorage.setItem('hms_offline:user', '7')
    const qc = new QueryClient({ defaultOptions: { queries: { retry: false } } })
    qc.setQueryData(['reservations', 'list', {}], { data: ['someone else'] })
    qc.setQueryData(['branding'], { name: 'Hotel' })
    const wrapper = ({ children }: { children: ReactNode }) => createElement(QueryClientProvider, { client: qc }, children)
    const { result } = renderHook(() => useLogin(), { wrapper })
    await act(async () => {
      result.current.mutate({ email: 'b@x.et', password: 'secret12345', remember: false })
    })
    await waitFor(() => expect(result.current.isSuccess).toBe(true))
    expect(qc.getQueryData(['reservations', 'list', {}])).toBeUndefined()
    expect(qc.getQueryData(['branding'])).toMatchObject({ name: 'Hotel' })
    expect(localStorage.getItem('hms_offline:7')).toBeNull()
  })

  it('shows the offline strip', async () => {
    mockApi({ 'GET /me': { body: makeMe() } })
    renderApp('/profile')
    await screen.findByRole('heading', { name: 'My profile' })
    onlineManager.setOnline(false)
    expect(await screen.findByText("You're offline.")).toBeInTheDocument()
  })
})
