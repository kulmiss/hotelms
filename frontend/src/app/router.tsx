import { lazy, Suspense, type ComponentType, type ReactNode } from 'react'
import { createBrowserRouter, Navigate, Outlet, useLocation } from 'react-router'
import { AppShell } from '@/components/layout/AppShell'
import { ProgressBar } from '@/components/layout/ProgressBar'
import { RequireAuth } from '@/components/layout/RequireAuth'
import { useMe } from '@/lib/auth'
import { useCan } from '@/lib/hotel'
import { useFrontDeskMode } from '@/lib/frontDeskMode'
import { RouteError } from '@/components/layout/RouteError'
import { ChangePasswordPage } from '@/pages/ChangePasswordPage'
import { LoginPage } from '@/pages/LoginPage'
import { NoAccessPage } from '@/pages/NoAccessPage'
import { NotFoundPage } from '@/pages/NotFoundPage'
import { PlaceholderPage } from '@/pages/PlaceholderPage'
import { adminNav, mainNav, REPORTS_PERMISSIONS } from './navigation'
import { pages } from './prefetch'

const DashboardPage = lazy(() => pages.dashboard().then((m) => ({ default: m.DashboardPage })))
const AdminDashboardPage = lazy(() => pages.adminDashboard().then((m) => ({ default: m.AdminDashboardPage })))
const HotelsPage = lazy(() => pages.hotels().then((m) => ({ default: m.HotelsPage })))
const NewHotelPage = lazy(() => pages.newHotel().then((m) => ({ default: m.NewHotelPage })))
const HotelPage = lazy(() => pages.hotel().then((m) => ({ default: m.HotelPage })))
const PlansPage = lazy(() => pages.plans().then((m) => ({ default: m.PlansPage })))
const PlatformSettingsPage = lazy(() => pages.platformSettings().then((m) => ({ default: m.PlatformSettingsPage })))
const SwitchesPage = lazy(() => pages.switches().then((m) => ({ default: m.SwitchesPage })))
const SupportInboxPage = lazy(() => pages.support().then((m) => ({ default: m.SupportInboxPage })))
const BookingRequestsPage = lazy(() => import('@/pages/reservations/BookingRequestsPage').then((m) => ({ default: m.BookingRequestsPage })))
const SignupsPage = lazy(() => pages.signups().then((m) => ({ default: m.SignupsPage })))
const SystemPage = lazy(() => pages.system().then((m) => ({ default: m.SystemPage })))
const TeamPage = lazy(() => pages.team().then((m) => ({ default: m.TeamPage })))
const PlatformActivityPage = lazy(() => pages.platformActivity().then((m) => ({ default: m.PlatformActivityPage })))
const HelpPage = lazy(() => pages.help().then((m) => ({ default: m.HelpPage })))
const PlatformReportsPage = lazy(() => pages.platformReports().then((m) => ({ default: m.PlatformReportsPage })))
const ForgotPasswordPage = lazy(() => import('@/pages/PasswordResetPages').then((m) => ({ default: m.ForgotPasswordPage })))
const ResetPasswordPage = lazy(() => import('@/pages/PasswordResetPages').then((m) => ({ default: m.ResetPasswordPage })))
const RegisterPage = lazy(() => import('@/pages/SignupPages').then((m) => ({ default: m.RegisterPage })))
const VerifyEmailPage = lazy(() => import('@/pages/SignupPages').then((m) => ({ default: m.VerifyEmailPage })))
const ConfirmEmailPage = lazy(() => import('@/pages/PasswordResetPages').then((m) => ({ default: m.ConfirmEmailPage })))
const TwoStepPage = lazy(() => pages.twoStep().then((m) => ({ default: m.TwoStepPage })))
const DevicesPage = lazy(() => pages.devices().then((m) => ({ default: m.DevicesPage })))
const ProfilePage = lazy(() => pages.profile().then((m) => ({ default: m.ProfilePage })))
const StaffPage = lazy(() => pages.staff().then((m) => ({ default: m.StaffPage })))
const StaffFormPage = lazy(() => pages.staffForm().then((m) => ({ default: m.StaffFormPage })))
const RolesPage = lazy(() => pages.roles().then((m) => ({ default: m.RolesPage })))
const RoleFormPage = lazy(() => pages.roleForm().then((m) => ({ default: m.RoleFormPage })))
const ActivityLogPage = lazy(() => pages.activityLog().then((m) => ({ default: m.ActivityLogPage })))
const GuestsPage = lazy(() => pages.guests().then((m) => ({ default: m.GuestsPage })))
const GuestPage = lazy(() => pages.guests().then((m) => ({ default: m.GuestPage })))
const ReservationsPage = lazy(() => pages.reservations().then((m) => ({ default: m.ReservationsPage })))
const ReservationPage = lazy(() => pages.reservation().then((m) => ({ default: m.ReservationPage })))
const ReservationFormPage = lazy(() => pages.reservationForm().then((m) => ({ default: m.ReservationFormPage })))
const RoomBoardPage = lazy(() => pages.roomBoard().then((m) => ({ default: m.RoomBoardPage })))
const WalkInPage = lazy(() => pages.walkIn().then((m) => ({ default: m.WalkInPage })))
const ChargeRoomPage = lazy(() => pages.chargeRoom().then((m) => ({ default: m.ChargeRoomPage })))
const RoomCalendarPage = lazy(() => pages.roomCalendar().then((m) => ({ default: m.RoomCalendarPage })))
const BillingPage = lazy(() => pages.billing().then((m) => ({ default: m.BillingPage })))
const InvoicePage = lazy(() => pages.invoice().then((m) => ({ default: m.InvoicePage })))
const InvoicePrintPage = lazy(() => pages.invoicePrint().then((m) => ({ default: m.InvoicePrintPage })))
const RegistrationCardPage = lazy(() => pages.registrationCard().then((m) => ({ default: m.RegistrationCardPage })))
const ReleasesPage = lazy(() => pages.releases().then((m) => ({ default: m.ReleasesPage })))
const WatchdogPage = lazy(() => pages.watchdog().then((m) => ({ default: m.WatchdogPage })))
const DocsPage = lazy(() => pages.docs().then((m) => ({ default: m.DocsPage })))
const ContentPage = lazy(() => pages.content().then((m) => ({ default: m.ContentPage })))
const WhatsNewPage = lazy(() => pages.whatsNew().then((m) => ({ default: m.WhatsNewPage })))
const SubscriptionInvoicePage = lazy(() => pages.subscriptionInvoice().then((m) => ({ default: m.SubscriptionInvoicePage })))
const ApprovalsPage = lazy(() => pages.approvals().then((m) => ({ default: m.ApprovalsPage })))
const FeedbackPage = lazy(() => pages.feedback().then((m) => ({ default: m.FeedbackPage })))
const RoomCardsPrintPage = lazy(() => pages.roomCards().then((m) => ({ default: m.RoomCardsPrintPage })))
const FrontDeskModePage = lazy(() => pages.frontDeskMode().then((m) => ({ default: m.FrontDeskModePage })))
const CashierPage = lazy(() => pages.cashier().then((m) => ({ default: m.CashierPage })))
const HousekeepingPage = lazy(() => pages.housekeeping().then((m) => ({ default: m.HousekeepingPage })))
const ShiftsPage = lazy(() => pages.shifts().then((m) => ({ default: m.ShiftsPage })))
const AttendancePage = lazy(() => pages.attendance().then((m) => ({ default: m.AttendancePage })))
const KioskPage = lazy(() => pages.kiosk().then((m) => ({ default: m.KioskPage })))
const ReportsPage = lazy(() => pages.reports().then((m) => ({ default: m.ReportsPage })))
const SetupPage = lazy(() => pages.setup().then((m) => ({ default: m.SetupPage })))
const SettingsLayout = lazy(() => pages.settingsLayout().then((m) => ({ default: m.SettingsLayout })))
const section = (name: string, load: () => Promise<unknown> = pages.settings) =>
  lazy(() => load().then((m) => ({ default: (m as Record<string, ComponentType>)[name] })))
const SETTINGS_PAGES: Record<string, ReturnType<typeof section>> = {
  profile: section('ProfileSettings'),
  branches: section('BranchesSettings'),
  'room-types': section('RoomTypesSettings', pages.roomSettings),
  rooms: section('RoomsSettings', pages.roomSettings),
  import: section('ImportSettings', pages.roomSettings),
  'calendar-sync': section('CalendarSyncSettings', pages.calendarSync),
  'rate-rules': section('RateRulesSettings', pages.roomSettings),
  holidays: section('HolidaysSettings', pages.roomSettings),
  'guest-types': section('GuestTypesSettings', pages.roomSettings),
  currencies: section('CurrenciesSettings'),
  taxes: section('TaxesSettings'),
  'payment-methods': section('PaymentMethodsSettings'),
  charges: section('ChargesSettings'),
  security: section('SecuritySettings'),
  automations: section('AutomationsSettings', pages.automationSettings),
  'booking-rules': section('BookingRulesSettings'),
  cancellation: section('CancellationSettings'),
  modules: section('ModulesSettings'),
  attendance: section('AttendanceSettings'),
  subscription: section('SubscriptionSettings'),
  'booking-page': section('BookingPageSettings'),
  'guest-messages': section('GuestMessagesSettings', pages.guestMessages),
}
const DesignSystemPage = lazy(() => pages.designSystem().then((m) => ({ default: m.DesignSystemPage })))

/** Shown for the split second a screen is still downloading. */
const page = (node: ReactNode) => <Suspense fallback={<ProgressBar />}>{node}</Suspense>

/** The HotelMS team goes to the Super Admin area; hotel staff to their hotel. */
/** "/" inside the app: the dashboard, keeping ?tab=… and other choices. */
function ToDashboard() {
  const { search } = useLocation()
  return <Navigate to={`/dashboard${search}`} replace />
}

function HomeRedirect() {
  const me = useMe()
  const can = useCan()
  const [frontDesk] = useFrontDeskMode(me.data?.user.id)
  if (me.data?.user.is_super_admin) return <Navigate to="/admin" replace />
  // A receptionist who turned on front desk mode starts there.
  if (frontDesk && can('frontdesk.view')) return <Navigate to="/front-desk" replace />
  // Restaurant / Bar staff only charge rooms: they start on "Charge a room".
  if (!can('dashboard.view') && !can('frontdesk.view') && can('charges.room')) return <Navigate to="/charge" replace />
  return page(<DashboardPage />)
}

/** Hotel screens: only for users whose role has the permission. */
function RequirePermission({ permission, standalone = false }: { permission: string | string[]; standalone?: boolean }) {
  const can = useCan()
  if (can(permission)) return <Outlet />
  // Full-screen pages (print, front desk, kiosk) have no app layout around them: give the message its own <main>.
  return standalone ? (
    <main>
      <NoAccessPage />
    </main>
  ) : (
    <NoAccessPage />
  )
}

/** Only HotelMS team members may open /admin; a page with a team permission also needs it (same rule as the sidebar). */
function RequireSuperAdmin() {
  const me = useMe()
  const { pathname } = useLocation()
  if (!me.data?.user.is_super_admin) return <NoAccessPage />
  const item = adminNav.filter((i) => i.path !== '/admin' && (pathname === i.path || pathname.startsWith(`${i.path}/`)))[0]
  const allowed = !item?.permission || [item.permission].flat().some((p) => me.data?.platform?.permissions.includes(p))
  return allowed ? <Outlet /> : <NoAccessPage />
}

export const routes = [
  {
    // A screen that breaks shows a friendly message (and reloads once after an update), never a blank page.
    errorElement: <RouteError />,
    children: [
      { path: '/login', element: <LoginPage /> },
      { path: '/forgot-password', element: page(<ForgotPasswordPage />) },
      { path: '/reset-password', element: page(<ResetPasswordPage />) },
      { path: '/confirm-email', element: page(<ConfirmEmailPage />) },
      { path: '/register', element: page(<RegisterPage />) },
      { path: '/verify-email', element: page(<VerifyEmailPage />) },
      {
        element: <RequireAuth />,
        children: [
          { path: '/change-password', element: <ChangePasswordPage /> },
          { path: '/two-step', element: page(<TwoStepPage />) },
          { path: '/setup', element: page(<SetupPage />) },
          {
            element: <RequirePermission permission="attendance.clock" standalone />,
            children: [{ path: '/kiosk', element: page(<KioskPage />) }],
          },
          {
            element: <RequirePermission permission="invoices.print" standalone />,
            children: [{ path: '/billing/:id/print', element: page(<InvoicePrintPage />) }],
          },
          {
            element: <RequirePermission permission="settings.rooms" standalone />,
            children: [{ path: '/room-cards/print', element: page(<RoomCardsPrintPage />) }],
          },
          {
            element: <RequirePermission permission="reservations.view" standalone />,
            children: [{ path: '/reservations/:id/registration-card', element: page(<RegistrationCardPage />) }],
          },
          {
            element: <RequirePermission permission="frontdesk.view" standalone />,
            children: [{ path: '/front-desk', element: page(<FrontDeskModePage />) }],
          },
          {
            element: <RequirePermission permission="subscription.view" />,
            children: [{ path: '/subscription-invoices/:id', element: page(<SubscriptionInvoicePage />) }],
          },
          {
            path: '/',
            element: <AppShell />,
            children: [
              // "/" is the public website on the server; inside the app it opens the dashboard.
              { index: true, element: <ToDashboard /> },
              { path: 'dashboard', element: <HomeRedirect /> },
              ...mainNav
                .filter((item) => !item.built)
                .map((item) => ({ path: item.path.slice(1), element: <PlaceholderPage item={item} /> })),
              {
                // A role with no report at all gets the no-access screen (QA #120), like every other blocked screen.
                element: <RequirePermission permission={REPORTS_PERMISSIONS} />,
                children: [{ path: 'reports', element: page(<ReportsPage />) }],
              },
              {
                element: <RequirePermission permission={['cashier.own_shift', 'cashier.view_all']} />,
                children: [{ path: 'cashier', element: page(<CashierPage />) }],
              },
              {
                element: <RequirePermission permission="housekeeping.view" />,
                children: [{ path: 'housekeeping', element: page(<HousekeepingPage />) }],
              },
              {
                element: <RequirePermission permission="shifts.view_own" />,
                children: [{ path: 'shifts', element: page(<ShiftsPage />) }],
              },
              {
                element: <RequirePermission permission={['attendance.clock', 'attendance.report']} />,
                children: [{ path: 'attendance', element: page(<AttendancePage />) }],
              },
              {
                element: <RequirePermission permission="frontdesk.view" />,
                children: [{ path: 'rooms', element: page(<RoomBoardPage />) }],
              },
              {
                element: <RequirePermission permission="charges.room" />,
                children: [{ path: 'charge', element: page(<ChargeRoomPage />) }],
              },
              {
                element: <RequirePermission permission="frontdesk.walk_in" />,
                children: [{ path: 'rooms/walk-in', element: page(<WalkInPage />) }],
              },
              {
                element: <RequirePermission permission="reservations.view" />,
                children: [{ path: 'rooms/:id/calendar', element: page(<RoomCalendarPage />) }],
              },
              {
                element: <RequirePermission permission="invoices.view" />,
                children: [
                  { path: 'billing', element: page(<BillingPage />) },
                  { path: 'billing/:id', element: page(<InvoicePage />) },
                ],
              },
              {
                element: <RequirePermission permission="guests.view" />,
                children: [
                  { path: 'guests', element: page(<GuestsPage />) },
                  { path: 'guests/:id', element: page(<GuestPage />) },
                ],
              },
              {
                element: <RequirePermission permission="guests.create_edit" />,
                children: [{ path: 'guests/new', element: page(<GuestPage />) }],
              },
              {
                element: <RequirePermission permission="reservations.view" />,
                children: [
                  { path: 'reservations', element: page(<ReservationsPage />) },
                  { path: 'reservations/:id', element: page(<ReservationPage />) },
                  { path: 'booking-requests', element: page(<BookingRequestsPage />) },
                ],
              },
              {
                element: <RequirePermission permission="reservations.create" />,
                children: [{ path: 'reservations/new', element: page(<ReservationFormPage />) }],
              },
              {
                element: <RequirePermission permission="reservations.edit" />,
                children: [{ path: 'reservations/:id/edit', element: page(<ReservationFormPage />) }],
              },
              {
                element: <RequirePermission permission="staff.view" />,
                children: [
                  { path: 'staff', element: page(<StaffPage />) },
                  { path: 'staff/:id', element: page(<StaffFormPage />) },
                ],
              },
              {
                element: <RequirePermission permission="staff.manage" />,
                children: [
                  { path: 'devices', element: page(<DevicesPage />) },
                  // Adding staff needs staff.manage (the server checks it too); staff.view alone may only look.
                  { path: 'staff/new', element: page(<StaffFormPage />) },
                ],
              },
              {
                element: <RequirePermission permission="roles.manage" />,
                children: [
                  { path: 'roles', element: page(<RolesPage />) },
                  { path: 'roles/new', element: page(<RoleFormPage />) },
                  { path: 'roles/:id', element: page(<RoleFormPage />) },
                ],
              },
              {
                path: 'settings',
                element: page(<SettingsLayout />),
                children: Object.entries(SETTINGS_PAGES).map(([key, Page]) => ({
                  path: key,
                  element: page(<Page />),
                })),
              },
              {
                element: <RequirePermission permission="activity_log.view" />,
                children: [{ path: 'activity-log', element: page(<ActivityLogPage />) }],
              },
              {
                path: 'admin',
                element: <RequireSuperAdmin />,
                children: [
                  { index: true, element: page(<AdminDashboardPage />) },
                  { path: 'hotels', element: page(<HotelsPage />) },
                  { path: 'hotels/new', element: page(<NewHotelPage />) },
                  { path: 'hotels/:id', element: page(<HotelPage />) },
                  { path: 'plans', element: page(<PlansPage />) },
                  { path: 'settings', element: page(<PlatformSettingsPage />) },
                  { path: 'reports', element: page(<PlatformReportsPage />) },
                  { path: 'switches', element: page(<SwitchesPage />) },
                  { path: 'support', element: page(<SupportInboxPage />) },
                  { path: 'signups', element: page(<SignupsPage />) },
                  { path: 'system', element: page(<SystemPage />) },
                  { path: 'team', element: page(<TeamPage />) },
                  { path: 'activity', element: page(<PlatformActivityPage />) },
                  { path: 'releases', element: page(<ReleasesPage />) },
                  { path: 'watchdog', element: page(<WatchdogPage />) },
                  { path: 'docs', element: page(<DocsPage />) },
                  { path: 'docs/pdf/:pdf', element: page(<DocsPage />) },
                  { path: 'docs/:name', element: page(<DocsPage />) },
                  { path: 'content', element: page(<ContentPage />) },
                ],
              },
              { path: 'profile', element: page(<ProfilePage />) },
              { path: 'help', element: page(<HelpPage />) },
              { path: 'whats-new', element: page(<WhatsNewPage />) },
              {
                element: <RequirePermission permission="approvals.decide" />,
                children: [{ path: 'approvals', element: page(<ApprovalsPage />) }],
              },
              {
                element: <RequirePermission permission="feedback.view" />,
                children: [{ path: 'feedback', element: page(<FeedbackPage />) }],
              },
              // Developer page: only while developing, never on a hotel's live site.
              ...(import.meta.env.DEV ? [{ path: 'design-system', element: page(<DesignSystemPage />) }] : []),
              { path: '*', element: <NotFoundPage /> },
            ],
          },
        ],
      },
    ],
  },
]

export const router = createBrowserRouter(routes)
