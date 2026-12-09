"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import {
  BarChart3Icon,
  ChevronDownIcon,
  ChevronsUpDownIcon,
  HistoryIcon,
  LogOutIcon,
  PackageIcon,
  SettingsIcon,
  ShoppingCartIcon,
} from "lucide-react";
import { useState } from "react";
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
  SidebarMenuSub,
  SidebarMenuSubButton,
  SidebarMenuSubItem,
  SidebarRail,
} from "@/components/ui/sidebar";
import type { Role } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { roleLabel } from "@/lib/format";
import { useOutlet } from "@/lib/outlet";
import { canManageStock } from "@/lib/permissions";

interface NavEntry {
  title: string;
  href: string;
  icon: React.ComponentType;
  /** false = belum dibuat: tampil nonaktif dengan tanda "Segera". */
  ready: boolean;
  /** Hanya tampil untuk peran ini; kosong = semua peran. */
  roles?: Role[];
}

const navItems: NavEntry[] = [
  { title: "Kasir", href: "/kasir", icon: ShoppingCartIcon, ready: true },
  { title: "Laporan", href: "/laporan", icon: BarChart3Icon, ready: false },
  // Khusus admin (BP-12: audit log hanya dibaca admin). Halamannya menyusul.
  { title: "Log aktivitas", href: "/log-aktivitas", icon: HistoryIcon, ready: false, roles: ["admin"] },
  { title: "Pengaturan", href: "/pengaturan", icon: SettingsIcon, ready: false, roles: ["admin"] },
];

interface ProdukChild {
  title: string;
  href: string;
  visible: (role: Role | undefined) => boolean;
}

/** Isi sub-menu Produk; setiap item hanya tampil untuk peran yang boleh membukanya. */
const produkChildren: ProdukChild[] = [
  { title: "Daftar produk", href: "/produk", visible: (role) => role === "admin" },
  { title: "Stok", href: "/produk/stok", visible: () => true },
  { title: "Barang masuk", href: "/produk/barang-masuk", visible: canManageStock },
  { title: "Stok opname", href: "/produk/opname", visible: canManageStock },
];

function initials(name: string): string {
  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? "")
    .join("");
}

function NavItem({ item, pathname }: { item: NavEntry; pathname: string }) {
  return (
    <SidebarMenuItem>
      {item.ready ? (
        <SidebarMenuButton tooltip={item.title} isActive={pathname.startsWith(item.href)} render={<Link href={item.href} />}>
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
  );
}

export function AppSidebar() {
  const pathname = usePathname();
  const { user, logout } = useAuth();
  const { outlet } = useOutlet();
  const inProduk = pathname === "/produk" || pathname.startsWith("/produk/");
  const visibleProdukChildren = produkChildren.filter((child) => child.visible(user?.role));
  // Sub-menu Produk terbuka otomatis saat pengguna berada di salah satu halamannya; bisa dibuka/ditutup manual.
  const [produkOpen, setProdukOpen] = useState(inProduk);
  const [wasInProduk, setWasInProduk] = useState(inProduk);
  if (inProduk !== wasInProduk) {
    setWasInProduk(inProduk);
    if (inProduk) setProdukOpen(true);
  }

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
            {navItems.slice(0, 1).map((item) => (
              <NavItem key={item.href} item={item} pathname={pathname} />
            ))}

            {visibleProdukChildren.length > 0 && (
              <SidebarMenuItem>
                <SidebarMenuButton
                  tooltip="Produk"
                  isActive={inProduk}
                  aria-expanded={produkOpen}
                  aria-controls="submenu-produk"
                  onClick={() => setProdukOpen((open) => !open)}
                >
                  <PackageIcon />
                  <span>Produk</span>
                  <ChevronDownIcon
                    className={`ml-auto transition-transform ${produkOpen ? "rotate-180" : ""}`}
                    aria-hidden
                  />
                </SidebarMenuButton>
                {produkOpen && (
                  <SidebarMenuSub id="submenu-produk">
                    {visibleProdukChildren.map((child) => (
                      <SidebarMenuSubItem key={child.href}>
                        <SidebarMenuSubButton isActive={pathname === child.href} render={<Link href={child.href} />}>
                          <span>{child.title}</span>
                        </SidebarMenuSubButton>
                      </SidebarMenuSubItem>
                    ))}
                  </SidebarMenuSub>
                )}
              </SidebarMenuItem>
            )}

            {navItems
              .slice(1)
              .filter((item) => !item.roles || (user && item.roles.includes(user.role)))
              .map((item) => (
              <NavItem key={item.href} item={item} pathname={pathname} />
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
