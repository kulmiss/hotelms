import { Link } from 'react-router'
import { useTranslation } from 'react-i18next'
import { ChevronsUpDown } from 'lucide-react'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from '@/components/shadcn/dropdown-menu'
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/shadcn/sidebar'
import { useMe } from '@/lib/auth'
import { BrandMark, useBrand } from '@/lib/brand'
import { useCurrentBranch } from '@/lib/branch'

/**
 * Top of the sidebar (template team switcher): brand logo and name from Super Admin branding,
 * and the branch this person works in. Hotel staff choose their branch here.
 */
export function BranchSwitcher() {
  const { t } = useTranslation()
  const { isMobile } = useSidebar()
  const me = useMe()
  const brand = useBrand()
  const { branches, current, select } = useCurrentBranch(me.data)
  const subtitle = me.data?.user.is_super_admin && !me.data.hotel ? t('topbar.hotelmsTeam') : (current?.name ?? me.data?.hotel?.name ?? '')

  const title = (
    <>
      <BrandMark className="size-8 rounded-lg" />
      <div className="grid flex-1 text-start text-sm leading-tight">
        <span className="truncate font-semibold">{brand.name}</span>
        {subtitle && <span className="truncate text-xs">{subtitle}</span>}
      </div>
    </>
  )

  // No branches (Super Admin): the brand, as a link home (like a logo; also keeps it reachable for screen readers).
  if (branches.length === 0) {
    return (
      <nav aria-label={brand.name}>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton size="lg" asChild>
              <Link to={me.data?.user.is_super_admin && !me.data.hotel ? '/admin' : '/'}>{title}</Link>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </nav>
    )
  }

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <SidebarMenuButton size="lg" className="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground">
              {title}
              {/* The name read out starts with the words on the button (WCAG 2.5.3, voice control). */}
              <span className="sr-only">{t('topbar.chooseBranch', { branch: current?.name ?? '' })}</span>
              <ChevronsUpDown aria-hidden className="ms-auto" />
            </SidebarMenuButton>
          </DropdownMenuTrigger>
          <DropdownMenuContent className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg" align="start" side={isMobile ? 'bottom' : 'right'} sideOffset={4}>
            <DropdownMenuLabel className="text-xs text-muted">{t('topbar.branch')}</DropdownMenuLabel>
            <DropdownMenuRadioGroup value={String(current?.id ?? '')} onValueChange={(v) => select(Number(v))}>
              {branches.map((b) => (
                <DropdownMenuRadioItem key={b.id} value={String(b.id)}>
                  {b.name}
                </DropdownMenuRadioItem>
              ))}
            </DropdownMenuRadioGroup>
          </DropdownMenuContent>
        </DropdownMenu>
      </SidebarMenuItem>
    </SidebarMenu>
  )
}
