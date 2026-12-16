"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { Logo } from "@/components/logo";
import { PasswordLoginForm } from "@/components/login/password-login-form";
import { PinLoginForm } from "@/components/login/pin-login-form";
import { ThemeToggle } from "@/components/theme-toggle";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { useAuth } from "@/lib/auth";

type Mode = "pin" | "password";

const MODES: { value: Mode; label: string; description: string }[] = [
  { value: "pin", label: "Kasir", description: "Masukkan ID kasir dan PIN" },
  { value: "password", label: "Username", description: "Masuk dengan username dan password" },
];

export default function LoginPage() {
  const router = useRouter();
  const { status } = useAuth();
  const [mode, setMode] = useState<Mode>("pin");

  useEffect(() => {
    if (status === "authenticated") router.replace("/kasir");
  }, [status, router]);

  const goToCashier = () => router.replace("/kasir");
  const active = MODES.find((m) => m.value === mode) ?? MODES[0];

  return (
    <main className="relative flex flex-1 items-center justify-center bg-muted/40 p-4">
      <div className="absolute top-3 right-3">
        <ThemeToggle />
      </div>
      <Card className="w-full max-w-sm">
        <CardHeader className="items-center text-center">
          <Logo size={64} className="mx-auto mb-2 rounded-2xl shadow-sm" />
          <CardTitle className="text-xl">POS Minimarket</CardTitle>
          <CardDescription>{active.description}</CardDescription>
        </CardHeader>
        <CardContent className="grid gap-4">
          <div role="tablist" aria-label="Cara masuk" className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1">
            {MODES.map((m) => (
              <Button
                key={m.value}
                type="button"
                role="tab"
                aria-selected={mode === m.value}
                variant={mode === m.value ? "default" : "ghost"}
                onClick={() => setMode(m.value)}
              >
                {m.label}
              </Button>
            ))}
          </div>
          {/* key: ganti cara masuk selalu mulai dari form kosong, tanpa error lama. */}
          {mode === "pin" ? (
            <PinLoginForm key="pin" onSuccess={goToCashier} />
          ) : (
            <PasswordLoginForm key="password" onSuccess={goToCashier} />
          )}
        </CardContent>
      </Card>
    </main>
  );
}
