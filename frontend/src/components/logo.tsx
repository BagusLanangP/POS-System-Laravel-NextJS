import Image from "next/image";
import logo from "../../public/logo.png";
import { cn } from "@/lib/utils";

/** Logo toko (public/logo.png, latar hijau tua). Diimpor supaya alamatnya berubah saat gambar diganti. */
export function Logo({ size = 32, className }: { size?: number; className?: string }) {
  return (
    <Image
      src={logo}
      alt="Logo toko"
      width={size}
      height={size}
      priority
      className={cn("shrink-0 rounded-lg", className)}
    />
  );
}
