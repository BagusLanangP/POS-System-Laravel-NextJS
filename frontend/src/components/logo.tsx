import Image from "next/image";
import { cn } from "@/lib/utils";

/** Logo toko (public/logo.png, latar hijau brand). */
export function Logo({ size = 32, className }: { size?: number; className?: string }) {
  return (
    <Image
      src="/logo.png"
      alt="Logo toko"
      width={size}
      height={size}
      priority
      className={cn("shrink-0 rounded-lg", className)}
    />
  );
}
