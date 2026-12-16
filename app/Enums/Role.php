<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Owner = 'owner';
    case StoreHead = 'store_head';
    case Supervisor = 'supervisor';
    case Cashier = 'cashier';

    /**
     * Admin dan owner bersifat global. Role lain wajib terikat ke satu gerai.
     */
    public function requiresOutlet(): bool
    {
        return ! in_array($this, [self::Admin, self::Owner], true);
    }

    /**
     * Role yang wajib punya PIN. Owner memakainya untuk konfirmasi
     * pembersihan log; kepala toko dan supervisor untuk menyetujui void.
     */
    public function requiresPin(): bool
    {
        return in_array($this, [self::Owner, self::StoreHead, self::Supervisor], true);
    }

    /**
     * Role yang boleh menyetujui void dengan PIN.
     */
    public function canApproveVoid(): bool
    {
        return in_array($this, [self::StoreHead, self::Supervisor], true);
    }

    /**
     * Role yang boleh masuk dengan kode kasir + PIN (login cepat di PC kasir).
     */
    public function canLoginWithPin(): bool
    {
        return $this === self::Cashier;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
