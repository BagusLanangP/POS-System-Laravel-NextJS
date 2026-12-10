"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import {
  BarChart3Icon,
  BoxesIcon,
  ChevronsUpDownIcon,
  LogOutIcon,
  PackageIcon,
  ShoppingCartIcon,
} from "lucide-react";
import { Logo } from "@/components/logo";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarGroup,
  SidebarGroupLabel,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuBadge,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarRail,
} from "@/components/ui/sidebar";
import { useAuth } from "@/lib/auth";
import { roleLabel } from "@/lib/format";
import { useOutlet } from "@/lib/outlet";

const navItems = [
  { title: "Kasir", href: "/kasir", icon: ShoppingCartIcon, ready: true as const },
  { title: "Produk", href: "/produk", icon: PackageIcon, ready: "admin" as const },
  { title: "Stok", href: "/stok", icon: BoxesIcon, ready: false },
  { title: "Laporan", href: "/laporan", icon: BarChart3Icon, ready: "supervising" as const },
];

function initials(name: string): string {
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? "")
    .join("");
}

export function AppSidebar() {
  const pathname = usePathname();
  const { user, logout } = useAuth();
  const { outlet } = useOutlet();

  return (
    <Sidebar collapsible="icon">
      <SidebarHeader>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton size="lg" render={<Link href="/kasir" />}>
              <Logo size={32} />
              <div className="grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold">POS Minimarket</span>
                <span className="truncate text-xs text-muted-foreground">
                  {outlet ? `${outlet.code} · ${outlet.name}` : "Memuat gerai…"}
                </span>
              </div>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>

      <SidebarContent>
        <SidebarGroup>
          <SidebarGroupLabel>Menu</SidebarGroupLabel>
          <SidebarMenu>
            {navItems
              // Laporan memang bukan untuk kasir, jadi disembunyikan (bukan ditandai "Segera").
              .filter((item) => !(item.ready === "supervising" && user?.role === "cashier"))
              .map((item) => (
              <SidebarMenuItem key={item.href}>
                {item.ready === true ||
                (item.ready === "admin" && user?.role === "admin") ||
                (item.ready === "supervising" && user && user.role !== "cashier") ? (
                  <SidebarMenuButton
                    tooltip={item.title}
                    isActive={pathname.startsWith(item.href)}
                    render={<Link href={item.href} />}
                  >
                    <item.icon />
                    <span>{item.title}</span>
                  </SidebarMenuButton>
                ) : (
                  <>
                    <SidebarMenuButton tooltip={`${item.title} (segera)`} disabled>
                      <item.icon />
                      <span>{item.title}</span>
                    </SidebarMenuButton>
                    <SidebarMenuBadge>Segera</SidebarMenuBadge>
                  </>
                )}
              </SidebarMenuItem>
            ))}
          </SidebarMenu>
        </SidebarGroup>
      </SidebarContent>

      <SidebarFooter>
        <SidebarMenu>
          <SidebarMenuItem>
            <DropdownMenu>
              <DropdownMenuTrigger
                render={
                  <SidebarMenuButton
                    size="lg"
                    className="data-popup-open:bg-sidebar-accent data-popup-open:text-sidebar-accent-foreground"
                  />
                }
              >
                <Avatar className="size-8 rounded-lg">
                  <AvatarFallback className="rounded-lg">{initials(user?.name ?? "?")}</AvatarFallback>
                </Avatar>
                <div className="grid flex-1 text-left text-sm leading-tight">
                  <span className="truncate font-medium">{user?.name}</span>
                  <span className="truncate text-xs text-muted-foreground">
                    {user ? roleLabel[user.role] : ""}
                  </span>
                </div>
                <ChevronsUpDownIcon className="ml-auto size-4" />
              </DropdownMenuTrigger>
              <DropdownMenuContent side="right" align="end" className="min-w-56">
                <DropdownMenuGroup>
                  <DropdownMenuLabel>
                    <div className="text-sm font-medium text-foreground">{user?.name}</div>
                    <div className="text-xs font-normal">@{user?.username}</div>
                  </DropdownMenuLabel>
                </DropdownMenuGroup>
                <DropdownMenuSeparator />
                <DropdownMenuItem onClick={() => void logout()}>
                  <LogOutIcon />
                  Keluar
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarFooter>
      <SidebarRail />
    </Sidebar>
  );
}
