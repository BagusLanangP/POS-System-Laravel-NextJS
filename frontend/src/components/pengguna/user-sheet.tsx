"use client";

import { useState } from "react";
import { Loader2Icon } from "lucide-react";
import { toast } from "sonner";
import { fieldErrors } from "@/components/produk/product-sheet";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { NativeSelect } from "@/components/ui/native-select";
import { Sheet, SheetContent, SheetDescription, SheetFooter, SheetHeader, SheetTitle } from "@/components/ui/sheet";
import { api, type Outlet, type Role, type UpdateUserBody, type User } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { roleLabel } from "@/lib/format";

const ROLES: Role[] = ["cashier", "supervisor", "store_head", "admin"];

/** Role global: tidak terikat ke satu gerai. */
const isGlobalRole = (role: Role) => role === "admin" || role === "owner";

/** Kepala toko dan supervisor memakai PIN untuk menyetujui void; owner untuk konfirmasi pembersihan log. */
const needsPin = (role: Role) => role === "store_head" || role === "supervisor" || role === "owner";

/** Hanya kasir yang bisa masuk dengan ID kasir + PIN. */
const canLoginWithPin = (role: Role) => role === "cashier";

/** Nama field di form (camelCase) yang berbeda dari nama field di respons error API (snake_case). */
const ERROR_KEYS: Partial<Record<keyof FormState, string>> = {
  outletId: "outlet_id",
  loginCode: "login_code",
  loginPin: "login_pin",
};

interface FormState {
  name: string;
  username: string;
  password: string;
  role: Role;
  outletId: string;
  pin: string;
  loginCode: string;
  loginPin: string;
  isActive: boolean;
}

const EMPTY_FORM: FormState = {
  name: "",
  username: "",
  password: "",
  role: "cashier",
  outletId: "",
  pin: "",
  loginCode: "",
  loginPin: "",
  isActive: true,
};

function formFrom(user: User): FormState {
  return {
    name: user.name,
    username: user.username,
    password: "",
    role: user.role,
    outletId: user.outlet_id ? String(user.outlet_id) : "",
    pin: "",
    loginCode: user.login_code ?? "",
    loginPin: "",
    isActive: user.is_active ?? true,
  };
}

interface UserSheetProps {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  /** null = tambah user baru. */
  user: User | null;
  outlets: Outlet[];
  onSaved: () => void;
}

export function UserSheet({ open, onOpenChange, user, outlets, onSaved }: UserSheetProps) {
  const { user: me } = useAuth();
  const [form, setForm] = useState<FormState>(EMPTY_FORM);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [formKey, setFormKey] = useState(0);

  const [wasOpen, setWasOpen] = useState(false);
  if (open !== wasOpen) {
    setWasOpen(open);
    if (open) {
      setForm(user ? formFrom(user) : EMPTY_FORM);
      setErrors({});
      setFormKey((k) => k + 1);
    }
  }

  const editing = user !== null;
  const isSelf = editing && me?.id === user.id;
  const isAdminRole = isGlobalRole(form.role);
  // Hanya owner yang boleh memberi role owner (admin tidak bisa menaikkan siapa pun).
  const roleChoices: Role[] = me?.role === "owner" || form.role === "owner" ? [...ROLES, "owner"] : ROLES;
  // Gerai nonaktif tidak bisa dipilih untuk user baru, kecuali itu gerai user yang sedang diubah.
  const outletChoices = outlets.filter((o) => o.is_active || String(o.id) === form.outletId);

  function set<K extends keyof FormState>(key: K, value: FormState[K]) {
    setForm((f) => ({ ...f, [key]: value }));
    setErrors((e) => ({ ...e, [ERROR_KEYS[key] ?? key]: "" }));
  }

  function validate(): Record<string, string> {
    const found: Record<string, string> = {};
    if (!form.name.trim()) found.name = "Nama wajib diisi.";
    if (!form.username.trim()) found.username = "Username wajib diisi.";
    if (!editing && !form.password) found.password = "Password wajib diisi.";
    if (form.password && form.password.length < 8) found.password = "Password minimal 8 karakter.";
    if (!isAdminRole && !form.outletId) found.outlet_id = "Pilih gerai.";
    if (needsPin(form.role)) {
      const hadPin = editing && user.has_pin === true;
      if (!form.pin && !hadPin) found.pin = "PIN wajib diisi untuk peran ini.";
      if (form.pin && !/^\d{4,6}$/.test(form.pin)) found.pin = "PIN harus 4–6 angka.";
    }
    if (canLoginWithPin(form.role)) {
      const hadLoginPin = editing && user.has_login_pin === true;
      if (form.loginCode && !/^\d{3,8}$/.test(form.loginCode)) found.login_code = "ID kasir harus 3–8 angka.";
      if (form.loginPin && !/^\d{6}$/.test(form.loginPin)) found.login_pin = "PIN login harus 6 angka.";
      if (form.loginPin && !form.loginCode) found.login_code = "Isi ID kasir untuk PIN ini.";
      if (form.loginCode && !form.loginPin && !hadLoginPin) found.login_pin = "PIN login wajib diisi bersama ID kasir.";
    }
    return found;
  }

  async function submit() {
    const found = validate();
    if (Object.keys(found).length > 0) {
      setErrors(found);
      return;
    }
    setBusy(true);
    setErrors({});
    try {
      const outletId = isAdminRole ? null : Number(form.outletId);
      const pin = needsPin(form.role) && form.pin ? form.pin : undefined;
      const loginPin = canLoginWithPin(form.role) && form.loginPin ? form.loginPin : undefined;
      if (editing) {
        const body: UpdateUserBody = {
          name: form.name.trim(),
          username: form.username.trim(),
          role: form.role,
          outlet_id: outletId,
          is_active: form.isActive,
        };
        if (form.password) body.password = form.password;
        if (pin) body.pin = pin;
        if (canLoginWithPin(form.role)) {
          // Kosong = cabut login PIN, jadi selalu dikirim untuk kasir.
          body.login_code = form.loginCode || null;
          if (loginPin) body.login_pin = loginPin;
        }
        await api.updateUser(user.id, body);
        toast.success("Pengguna diperbarui.");
      } else {
        await api.createUser({
          name: form.name.trim(),
          username: form.username.trim(),
          password: form.password,
          role: form.role,
          outlet_id: outletId,
          ...(pin ? { pin } : {}),
          ...(canLoginWithPin(form.role) && form.loginCode ? { login_code: form.loginCode } : {}),
          ...(loginPin ? { login_pin: loginPin } : {}),
        });
        toast.success("Pengguna dibuat.");
      }
      onSaved();
      onOpenChange(false);
    } catch (e) {
      setErrors(fieldErrors(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Sheet open={open} onOpenChange={(next) => !busy && onOpenChange(next)}>
      <SheetContent className="w-full gap-0 sm:max-w-md">
        <SheetHeader className="border-b">
          <SheetTitle>{editing ? "Ubah pengguna" : "Tambah pengguna"}</SheetTitle>
          <SheetDescription>
            {editing ? user.username : "Buat akun untuk kasir, supervisor, kepala toko, atau admin."}
          </SheetDescription>
        </SheetHeader>

        <form
          key={formKey}
          className="flex min-h-0 flex-1 flex-col"
          onSubmit={(e) => {
            e.preventDefault();
            void submit();
          }}
        >
          <div className="grid flex-1 content-start gap-4 overflow-y-auto p-4">
            <Field label="Nama" htmlFor="user-name" error={errors.name}>
              <Input
                id="user-name"
                autoComplete="off"
                maxLength={100}
                disabled={busy}
                value={form.name}
                aria-invalid={errors.name ? true : undefined}
                onChange={(e) => set("name", e.target.value)}
              />
            </Field>

            <Field label="Username" htmlFor="user-username" error={errors.username}>
              <Input
                id="user-username"
                autoComplete="off"
                autoCapitalize="none"
                maxLength={50}
                disabled={busy}
                value={form.username}
                aria-invalid={errors.username ? true : undefined}
                onChange={(e) => set("username", e.target.value)}
              />
              <p className="text-xs text-muted-foreground">Dipakai untuk masuk. Huruf, angka, strip, dan garis bawah.</p>
            </Field>

            <Field label={editing ? "Password baru" : "Password"} htmlFor="user-password" error={errors.password}>
              <Input
                id="user-password"
                type="password"
                autoComplete="new-password"
                disabled={busy}
                value={form.password}
                aria-invalid={errors.password ? true : undefined}
                onChange={(e) => set("password", e.target.value)}
              />
              <p className="text-xs text-muted-foreground">
                {editing ? "Kosongkan untuk tidak mengubah password. " : ""}Minimal 8 karakter.
              </p>
            </Field>

            <Field label="Peran" htmlFor="user-role" error={errors.role}>
              <NativeSelect
                id="user-role"
                className="w-full"
                disabled={busy || isSelf}
                value={form.role}
                onChange={(e) => set("role", e.target.value as Role)}
              >
                {roleChoices.map((role) => (
                  <option key={role} value={role}>
                    {roleLabel[role]}
                  </option>
                ))}
              </NativeSelect>
              {isSelf && <p className="text-xs text-muted-foreground">Peran akun Anda sendiri tidak bisa diubah.</p>}
            </Field>

            {isAdminRole ? (
              <p className="rounded-md bg-muted px-2.5 py-1.5 text-xs text-muted-foreground">
                {form.role === "owner" ? "Owner" : "Admin"} tidak terikat ke satu gerai dan bisa mengelola semua gerai.
              </p>
            ) : (
              <Field label="Gerai" htmlFor="user-outlet" error={errors.outlet_id}>
                <NativeSelect
                  id="user-outlet"
                  className="w-full"
                  disabled={busy}
                  value={form.outletId}
                  onChange={(e) => set("outletId", e.target.value)}
                >
                  <option value="">Pilih gerai</option>
                  {outletChoices.map((o) => (
                    <option key={o.id} value={o.id}>
                      {o.code} · {o.name}
                    </option>
                  ))}
                </NativeSelect>
              </Field>
            )}

            {needsPin(form.role) && (
              <Field label={editing && user.has_pin ? "PIN baru" : "PIN"} htmlFor="user-pin" error={errors.pin}>
                <Input
                  id="user-pin"
                  type="password"
                  inputMode="numeric"
                  autoComplete="off"
                  maxLength={6}
                  disabled={busy}
                  value={form.pin}
                  aria-invalid={errors.pin ? true : undefined}
                  onChange={(e) => set("pin", e.target.value.replace(/\D/g, ""))}
                />
                <p className="text-xs text-muted-foreground">
                  {editing && user.has_pin ? "Kosongkan untuk tidak mengubah PIN. " : ""}4–6 angka, dipakai untuk
                  {form.role === "owner" ? "konfirmasi pembersihan log." : "menyetujui void."}
                </p>
              </Field>
            )}

            {canLoginWithPin(form.role) && (
              <div className="grid gap-4 rounded-lg border bg-card p-3">
                <div>
                  <p className="text-sm font-medium">Login cepat kasir</p>
                  <p className="text-xs text-muted-foreground">
                    Kasir masuk dengan ID kasir dan PIN tanpa mengetik password. Boleh dikosongkan.
                  </p>
                </div>
                <Field label="ID kasir" htmlFor="user-login-code" error={errors.login_code}>
                  <Input
                    id="user-login-code"
                    inputMode="numeric"
                    autoComplete="off"
                    maxLength={8}
                    disabled={busy}
                    value={form.loginCode}
                    aria-invalid={errors.login_code ? true : undefined}
                    onChange={(e) => set("loginCode", e.target.value.replace(/\D/g, ""))}
                  />
                  <p className="text-xs text-muted-foreground">
                    3–8 angka, harus unik.{editing && user.login_code ? " Kosongkan untuk mencabut login PIN." : ""}
                  </p>
                </Field>
                <Field
                  label={editing && user.has_login_pin ? "PIN login baru" : "PIN login"}
                  htmlFor="user-login-pin"
                  error={errors.login_pin}
                >
                  <Input
                    id="user-login-pin"
                    type="password"
                    inputMode="numeric"
                    autoComplete="off"
                    maxLength={6}
                    disabled={busy}
                    value={form.loginPin}
                    aria-invalid={errors.login_pin ? true : undefined}
                    onChange={(e) => set("loginPin", e.target.value.replace(/\D/g, ""))}
                  />
                  <p className="text-xs text-muted-foreground">
                    {editing && user.has_login_pin ? "Kosongkan untuk tidak mengubah PIN. " : ""}6 angka. Berbeda dari
                    PIN void milik supervisor.
                  </p>
                </Field>
              </div>
            )}

            {editing && (
              <label className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  className="size-4 accent-primary"
                  disabled={busy || isSelf}
                  checked={form.isActive}
                  onChange={(e) => set("isActive", e.target.checked)}
                />
                Aktif (bisa masuk ke aplikasi)
              </label>
            )}

            {errors._form && (
              <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
                {errors._form}
              </p>
            )}
          </div>

          <SheetFooter className="flex-row justify-end border-t">
            <Button type="submit" disabled={busy}>
              {busy && <Loader2Icon className="animate-spin" />}
              Simpan
            </Button>
          </SheetFooter>
        </form>
      </SheetContent>
    </Sheet>
  );
}

function Field({
  label,
  htmlFor,
  error,
  children,
}: {
  label: string;
  htmlFor?: string;
  error: string | null | undefined;
  children: React.ReactNode;
}) {
  return (
    <div className="grid gap-1.5">
      <Label htmlFor={htmlFor}>{label}</Label>
      {children}
      {error && <p className="text-xs text-destructive">{error}</p>}
    </div>
  );
}
