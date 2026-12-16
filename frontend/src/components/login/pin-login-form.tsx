"use client";

import { useRef, useState } from "react";
import { Loader2Icon } from "lucide-react";
import { loginErrorMessage } from "@/components/login/login-error";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useAuth } from "@/lib/auth";

const CODE_MIN_LENGTH = 3;
const PIN_LENGTH = 6;

const digitsOnly = (value: string) => value.replace(/\D/g, "");

/**
 * Login cepat kasir: ID kasir + PIN 6 angka. Begitu PIN lengkap, form langsung
 * dikirim tanpa menekan tombol. PIN dikosongkan lagi kalau salah.
 */
export function PinLoginForm({ onSuccess }: { onSuccess: () => void }) {
  const { loginWithPin } = useAuth();
  const pinInput = useRef<HTMLInputElement>(null);
  const [code, setCode] = useState("");
  const [pin, setPin] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  async function attempt(nextCode: string, nextPin: string) {
    setError(null);
    setSubmitting(true);
    try {
      await loginWithPin(nextCode, nextPin);
      onSuccess();
    } catch (e) {
      setError(loginErrorMessage(e));
      setPin("");
      setSubmitting(false);
      // Input yang disabled kehilangan fokus, jadi fokus dikembalikan setelah aktif lagi.
      requestAnimationFrame(() => pinInput.current?.focus());
    }
  }

  function onPinChange(value: string) {
    const next = digitsOnly(value).slice(0, PIN_LENGTH);
    setPin(next);
    if (next.length === PIN_LENGTH && code.length >= CODE_MIN_LENGTH) void attempt(code, next);
  }

  return (
    <form
      className="grid gap-4"
      onSubmit={(e) => {
        e.preventDefault();
        if (code.length >= CODE_MIN_LENGTH && pin.length === PIN_LENGTH) void attempt(code, pin);
        else pinInput.current?.focus();
      }}
    >
      <div className="grid gap-2">
        <Label htmlFor="login-code">ID kasir</Label>
        <Input
          id="login-code"
          autoFocus
          autoComplete="off"
          inputMode="numeric"
          maxLength={8}
          disabled={submitting}
          value={code}
          onChange={(e) => setCode(digitsOnly(e.target.value))}
          className="h-10 text-center font-mono text-lg tracking-widest"
        />
      </div>
      <div className="grid gap-2">
        <Label htmlFor="login-pin">PIN</Label>
        <Input
          id="login-pin"
          ref={pinInput}
          type="password"
          autoComplete="off"
          inputMode="numeric"
          maxLength={PIN_LENGTH}
          disabled={submitting}
          value={pin}
          onChange={(e) => onPinChange(e.target.value)}
          className="h-10 text-center font-mono text-lg tracking-widest"
        />
        <p className="text-xs text-muted-foreground">Masuk otomatis setelah {PIN_LENGTH} angka PIN.</p>
      </div>
      {error && (
        <p role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">
          {error}
        </p>
      )}
      {submitting && (
        <p className="flex items-center justify-center gap-2 text-sm text-muted-foreground">
          <Loader2Icon className="size-4 animate-spin" />
          Memeriksa…
        </p>
      )}
    </form>
  );
}
