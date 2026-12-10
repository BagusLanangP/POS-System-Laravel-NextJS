"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { Loader2Icon } from "lucide-react";
import { Logo } from "@/components/logo";
import { ThemeToggle } from "@/components/theme-toggle";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth";

const errorMessages: Record<string, string> = {
  INVALID_CREDENTIALS: "Username atau password salah.",
  USER_INACTIVE: "Akun ini sudah dinonaktifkan. Hubungi admin.",
  OUTLET_INACTIVE: "Gerai akun ini sedang nonaktif. Hubungi admin.",
  TOO_MANY_REQUESTS: "Terlalu banyak percobaan. Tunggu satu menit lalu coba lagi.",
  NETWORK_ERROR: "Tidak bisa terhubung ke server. Periksa koneksi jaringan toko.",
};

export default function LoginPage() {
  const router = useRouter();
  const { login, status } = useAuth();
  const [username, setUsername] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    if (status === "authenticated") router.replace("/kasir");
  }, [status, router]);

  async function onSubmit(event: React.FormEvent) {
    event.preventDefault();
    setError(null);
    setSubmitting(true);
    try {
      await login(username.trim(), password);
      router.replace("/kasir");
    } catch (e) {
      const code = e instanceof ApiError ? e.code : "";
      setError(errorMessages[code] ?? (e instanceof ApiError ? e.message : "Gagal masuk."));
      setSubmitting(false);
    }
  }

  return (
    <main className="relative flex flex-1 items-center justify-center bg-muted/40 p-4">
      <div className="absolute top-3 right-3">
        <ThemeToggle />
      </div>
      <Card className="w-full max-w-sm">
        <CardHeader className="items-center text-center">
          <Logo size={64} className="mx-auto mb-2 rounded-2xl shadow-sm" />
          <CardTitle className="text-xl">POS Minimarket</CardTitle>
          <CardDescription>Masuk untuk mulai berjualan</CardDescription>
        </CardHeader>
        <CardContent>
          <form onSubmit={onSubmit} className="grid gap-4">
            <div className="grid gap-2">
              <Label htmlFor="username">Username</Label>
              <Input
                id="username"
                autoFocus
                autoComplete="username"
                value={username}
                onChange={(e) => setUsername(e.target.value)}
                required
              />
            </div>
            <div className="grid gap-2">
              <Label htmlFor="password">Password</Label>
              <Input
                id="password"
                type="password"
                autoComplete="current-password"
                value={password}
                onChange={(e) => setPassword(e.target.value)}
                required
              />
            </div>
            {error && (
              <p role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">
                {error}
              </p>
            )}
            <Button type="submit" size="lg" disabled={submitting} className="h-10">
              {submitting && <Loader2Icon className="animate-spin" />}
              Masuk
            </Button>
          </form>
        </CardContent>
      </Card>
    </main>
  );
}
