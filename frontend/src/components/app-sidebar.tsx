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
import { canManageStock, isAdminLevel } from "@/lib/permissions";

interface NavEntry {
  title: string;
  href: string;
  icon: React.ComponentType;
  /** false = belum dibuat: tampil nonaktif dengan tanda "Segera". */
  ready: boolean;
  /** Hanya tampil untuk peran ini; kosong = semua peran. */
  roles?: Role[];
}

const kasirItem: NavEntry = { title: "Kasir", href: "/kasir", icon: ShoppingCartIcon, ready: true };

const otherItems: NavEntry[] = [
  // BP-11: laporan bukan untuk kasir.
  { title: "Laporan", href: "/laporan", icon: BarChart3Icon, ready: true, roles: ["owner", "admin", "store_head", "supervisor"] },
  // BP-12: log aktivitas hanya untuk admin dan owner.
  { title: "Log aktivitas", href: "/log-aktivitas", icon: HistoryIcon, ready: true, roles: ["owner", "admin"] },
];

interface NavChild {
  title: string;
  href: string;
  /** Peran yang boleh melihat item ini. */
  visible: (role: Role | undefined) => boolean;
  /** false = halaman belum dibuat: tampil nonaktif dengan tanda "Segera". Bawaan true. */
  ready?: boolean;
}

interface NavGroupSpec {
  id: string;
  title: string;
  icon: React.ComponentType;
  /** Grup dianggap aktif (dan terbuka otomatis) saat alamat halaman berawalan ini. */
  basePath: string;
  children: NavChild[];
}


const produkGroup: NavGroupSpec = {
  id: "produk",
  title: "Produk",
  icon: PackageIcon,
  basePath: "/produk",
  children: [
    { title: "Daftar produk", href: "/produk", visible: isAdminLevel },
    { title: "Stok", href: "/produk/stok", visible: () => true },
    { title: "Barang masuk", href: "/produk/barang-masuk", visible: canManageStock },
    { title: "Stok opname", href: "/produk/opname", visible: canManageStock },
    { title: "Promo", href: "/produk/promo", visible: canManageStock },
  ],
};

/** Pengaturan khusus admin. Yang belum dibuat ditandai ready: false. */
const pengaturanGroup: NavGroupSpec = {
  id: "pengaturan",
  title: "Pengaturan",
  icon: SettingsIcon,
  basePath: "/pengaturan",
  children: [
    { title: "Pengguna", href: "/pengaturan/pengguna", visible: isAdminLevel },
    { title: "Peran", href: "/pengaturan/peran", visible: isAdminLevel, ready: false },
    { title: "Hak akses", href: "/pengaturan/hak-akses", visible: isAdminLevel, ready: false },
    { title: "Gerai", href: "/pengaturan/gerai", visible: isAdminLevel, ready: false },
    { title: "Kategori produk", href: "/pengaturan/kategori", visible: isAdminLevel },
    { title: "Kategori kas", href: "/pengaturan/kategori-kas", visible: isAdminLevel },
    { title: "Struk & printer", href: "/pengaturan/struk", visible: isAdminLevel, ready: false },
  ],
};

/** Menu halaman yang sedang dibuka: hijau tua, sama dengan kepala tabel kasir. */
const activeClass =
  "data-active:bg-sidebar-primary data-active:font-semibold data-active:text-sidebar-primary-foreground data-active:hover:bg-sidebar-primary data-active:hover:text-sidebar-primary-foreground";
/** Grup yang terbuka cukup hijau muda karena anaknya yang disorot; saat sidebar diciutkan ikonnya yang disorot. */
const openGroupClass =
  "group-data-[collapsible=icon]:data-active:bg-sidebar-primary group-data-[collapsible=icon]:data-active:text-sidebar-primary-foreground";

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
        <SidebarMenuButton
          tooltip={item.title}
          isActive={pathname.startsWith(item.href)}
          className={activeClass}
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
  );
}

function NavGroup({ group, pathname, role }: { group: NavGroupSpec; pathname: string; role: Role | undefined }) {
  const inGroup = pathname === group.basePath || pathname.startsWith(`${group.basePath}/`);
  // Terbuka otomatis saat pengguna masuk ke salah satu halamannya; tetap bisa dibuka/ditutup manual.
  const [open, setOpen] = useState(inGroup);
  const [wasInGroup, setWasInGroup] = useState(inGroup);
  if (inGroup !== wasInGroup) {
    setWasInGroup(inGroup);
    if (inGroup) setOpen(true);
  }

  const children = group.children.filter((child) => child.visible(role));
  if (children.length === 0) return null;

  const submenuId = `submenu-${group.id}`;
  return (
    <SidebarMenuItem>
      <SidebarMenuButton
        tooltip={group.title}
        isActive={inGroup}
        className={open ? openGroupClass : activeClass}
        aria-expanded={open}
        aria-controls={submenuId}
        onClick={() => setOpen((value) => !value)}
      >
        <group.icon />
        <span>{group.title}</span>
        <ChevronDownIcon className={`ml-auto transition-transform ${open ? "rotate-180" : ""}`} aria-hidden />
      </SidebarMenuButton>
      {open && (
        <SidebarMenuSub id={submenuId}>
          {children.map((child) => (
            <SidebarMenuSubItem key={child.href}>
              {child.ready === false ? (
                <SidebarMenuSubButton aria-disabled render={<span />}>
                  <span>{child.title}</span>
                  <span className="ml-auto text-[10px] text-muted-foreground">Segera</span>
                </SidebarMenuSubButton>
              ) : (
                <SidebarMenuSubButton
                  isActive={pathname === child.href}
                  className={activeClass}
                  render={<Link href={child.href} />}
                >
                  <span>{child.title}</span>
                </SidebarMenuSubButton>
              )}
            </SidebarMenuSubItem>
          ))}
        </SidebarMenuSub>
      )}
    </SidebarMenuItem>
  );
}

export function AppSidebar() {
  const pathname = usePathname();
  const { user, logout } = useAuth();
  const { outlet } = useOutlet();
  return (
    <Sidebar collapsible="icon">
      <SidebarHeader className="h-14 shrink-0 justify-center border-b border-sidebar-border py-0">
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
            <NavItem item={kasirItem} pathname={pathname} />
            <NavGroup group={produkGroup} pathname={pathname} role={user?.role} />
            {otherItems
              .filter((item) => !item.roles || (user && item.roles.includes(user.role)))
              .map((item) => (
                <NavItem key={item.href} item={item} pathname={pathname} />
              ))}
            <NavGroup group={pengaturanGroup} pathname={pathname} role={user?.role} />
          </SidebarMenu>
        </SidebarGroup>
      </SidebarContent>

      <SidebarFooter className="border-t border-sidebar-border">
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
