"use client";

import { createContext, useCallback, useContext, useEffect, useState } from "react";
import { api, getToken, setToken, type User } from "@/lib/api";

type Status = "loading" | "authenticated" | "guest";

interface AuthContextValue {
  user: User | null;
  status: Status;
  login: (username: string, password: string) => Promise<void>;
  loginWithPin: (loginCode: string, pin: string) => Promise<void>;
  logout: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [status, setStatus] = useState<Status>("loading");

  // Saat aplikasi dibuka, cek apakah token tersimpan masih berlaku.
  useEffect(() => {
    let cancelled = false;

    async function restore(): Promise<User | null> {
      if (!getToken()) return null;
      try {
        return (await api.me()).data;
      } catch {
        setToken(null);
        return null;
      }
    }

    void restore().then((restored) => {
      if (cancelled) return;
      setUser(restored);
      setStatus(restored ? "authenticated" : "guest");
    });

    return () => {
      cancelled = true;
    };
  }, []);

  // Token kedaluwarsa atau dicabut di tengah pemakaian.
  useEffect(() => {
    const onUnauthenticated = () => {
      setUser(null);
      setStatus("guest");
    };
    window.addEventListener("pos:unauthenticated", onUnauthenticated);
    return () => window.removeEventListener("pos:unauthenticated", onUnauthenticated);
  }, []);

  const startSession = useCallback((session: { token: string; user: User }) => {
    setToken(session.token);
    setUser(session.user);
    setStatus("authenticated");
  }, []);

  const login = useCallback(
    async (username: string, password: string) => startSession((await api.login(username, password)).data),
    [startSession],
  );

  const loginWithPin = useCallback(
    async (loginCode: string, pin: string) => startSession((await api.loginWithPin(loginCode, pin)).data),
    [startSession],
  );

  const logout = useCallback(async () => {
    try {
      await api.logout();
    } catch {
      // Token sudah tidak berlaku: tetap keluar di sisi browser.
    }
    setToken(null);
    setUser(null);
    setStatus("guest");
  }, []);

  return (
    <AuthContext.Provider value={{ user, status, login, loginWithPin, logout }}>{children}</AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error("useAuth harus dipakai di dalam AuthProvider");
  return context;
}
