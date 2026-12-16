import { ApiError } from "@/lib/api";

/** Pesan yang lebih ramah daripada pesan mentah server untuk kegagalan umum. */
const friendlyMessages: Record<string, string> = {
  USER_INACTIVE: "Akun ini sudah dinonaktifkan. Hubungi admin.",
  OUTLET_INACTIVE: "Gerai akun ini sedang nonaktif. Hubungi admin.",
  TOO_MANY_REQUESTS: "Terlalu banyak percobaan. Tunggu satu menit lalu coba lagi.",
  NETWORK_ERROR: "Tidak bisa terhubung ke server. Periksa koneksi jaringan toko.",
};

/**
 * Kode lain (INVALID_CREDENTIALS, LOGIN_PIN_LOCKED) memakai pesan server,
 * karena bunyinya berbeda untuk login password dan login PIN.
 */
export function loginErrorMessage(error: unknown): string {
  if (!(error instanceof ApiError)) return "Gagal masuk.";
  return friendlyMessages[error.code] ?? error.message;
}
