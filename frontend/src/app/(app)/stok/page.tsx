import { redirect } from "next/navigation";

// Alamat lama: halaman stok sekarang ada di bawah menu Produk.
export default function StokRedirect() {
  redirect("/produk/stok");
}
