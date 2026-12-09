"use client";

import { usePathname } from "next/navigation";
import { useState } from "react";
import { StockWorkspace, stockSectionFor } from "@/components/stok/stock-workspace";

/**
 * Semua halaman di bawah /produk: Daftar produk (page.tsx) dan tiga halaman stok. Halaman stok
 * dirender oleh StockWorkspace dan terus terpasang setelah dibuka pertama kali, jadi isian form
 * Barang masuk dan Stok opname tidak hilang saat pengguna pindah menu.
 */
export default function ProdukLayout({ children }: { children: React.ReactNode }) {
  const section = stockSectionFor(usePathname());
  const [mounted, setMounted] = useState(section !== null);
  if (section !== null && !mounted) setMounted(true);

  return (
    <div className="h-full">
      {mounted && <StockWorkspace section={section} />}
      {section === null && children}
    </div>
  );
}
