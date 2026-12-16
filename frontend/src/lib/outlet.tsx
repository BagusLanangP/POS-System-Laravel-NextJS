"use client";

import { createContext, useContext, useEffect, useState } from "react";
import { api, type Outlet } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { isAdminLevel } from "@/lib/permissions";

interface OutletContextValue {
  outlet: Outlet | null;
  /** true kalau admin dan belum ada gerai aktif sama sekali */
  missing: boolean;
}

const OutletContext = createContext<OutletContextValue>({ outlet: null, missing: false });

/**
 * Gerai yang sedang dipakai berjualan. Untuk role selain admin, ini selalu gerai
 * user. Admin tidak terikat gerai, jadi dipakai gerai aktif pertama (toko saat
 * ini hanya punya satu gerai).
 */
export function OutletProvider({ children }: { children: React.ReactNode }) {
  const { user } = useAuth();
  const [adminOutlet, setAdminOutlet] = useState<Outlet | null>(null);
  const [missing, setMissing] = useState(false);
  const isAdmin = isAdminLevel(user?.role);

  useEffect(() => {
    if (!isAdmin) return;
    api
      .outlets()
      .then(({ data }) => {
        const first = data.find((o) => o.is_active) ?? null;
        setAdminOutlet(first);
        setMissing(first === null);
      })
      .catch(() => setMissing(true));
  }, [isAdmin]);

  const outlet = isAdmin ? adminOutlet : (user?.outlet ?? null);

  return (
    <OutletContext.Provider value={{ outlet, missing: isAdmin && missing }}>
      {children}
    </OutletContext.Provider>
  );
}

export function useOutlet(): OutletContextValue {
  return useContext(OutletContext);
}
