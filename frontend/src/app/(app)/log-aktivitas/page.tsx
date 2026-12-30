"use client";

import { LogScreen } from "@/components/log-aktivitas/log-screen";
import { ThemeToggle } from "@/components/theme-toggle";
import { Separator } from "@/components/ui/separator";
import { SidebarTrigger } from "@/components/ui/sidebar";
import { useAuth } from "@/lib/auth";
import { canViewAuditLog, isOwner } from "@/lib/permissions";

export default function LogAktivitasPage() {
  const { user } = useAuth();

  return (
    <div className="flex h-full flex-col">
      <header className="flex h-14 shrink-0 items-center gap-2 border-b bg-card px-4">
        <SidebarTrigger className="-ml-1" />
        <Separator orientation="vertical" className="mr-1 data-vertical:h-4 data-vertical:self-center" />
        <h1 className="font-semibold">Log aktivitas</h1>
        <div className="ml-auto">
          <ThemeToggle />
        </div>
      </header>
      {canViewAuditLog(user?.role) ? (
        <LogScreen canPurge={isOwner(user?.role)} />
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-muted-foreground">
          Halaman ini untuk admin dan owner.
        </div>
      )}
    </div>
  );
}
