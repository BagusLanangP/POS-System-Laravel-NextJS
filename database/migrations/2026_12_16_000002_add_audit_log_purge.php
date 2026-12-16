<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Pembersihan log yang terkontrol (ADR-0009).
     *
     * - UPDATE selalu ditolak.
     * - DELETE hanya lolos bila flag transaksi app.audit_purge = 'on' DAN baris
     *   berumur >= 30 hari. Lantai 30 hari ada di trigger sendiri, jadi flag
     *   yang diset tangan lewat SQL pun tidak bisa menghapus log baru.
     * - Jalur resmi: purge_audit_logs(batas, min_hari).
     */
    public function up(): void
    {
        DB::statement('CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = \'DELETE\' AND current_setting(\'app.audit_purge\', true) = \'on\' THEN
                    IF OLD.created_at > now() - interval \'30 days\' THEN
                        RAISE EXCEPTION \'audit_logs retention floor: rows younger than 30 days cannot be deleted\';
                    END IF;

                    RETURN OLD;
                END IF;

                RAISE EXCEPTION \'audit_logs is append-only: % is not allowed\', TG_OP;
            END;
        $$ LANGUAGE plpgsql');

        DB::statement('CREATE OR REPLACE FUNCTION purge_audit_logs(p_before timestamptz, p_min_days integer) RETURNS bigint AS $$
            DECLARE
                deleted bigint;
            BEGIN
                IF p_min_days < 30 THEN
                    RAISE EXCEPTION \'purge_audit_logs: minimum age must be at least 30 days\';
                END IF;

                IF p_before > now() - (p_min_days * interval \'1 day\') THEN
                    RAISE EXCEPTION \'purge_audit_logs: cutoff is newer than % days\', p_min_days;
                END IF;

                PERFORM set_config(\'app.audit_purge\', \'on\', true);
                DELETE FROM audit_logs WHERE created_at < p_before;
                GET DIAGNOSTICS deleted = ROW_COUNT;
                PERFORM set_config(\'app.audit_purge\', \'off\', true);

                RETURN deleted;
            END;
        $$ LANGUAGE plpgsql');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS purge_audit_logs(timestamptz, integer)');

        // Kembalikan trigger append-only murni (migration create_audit_logs_table).
        DB::statement('CREATE OR REPLACE FUNCTION audit_logs_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION \'audit_logs is append-only: % is not allowed\', TG_OP;
            END;
        $$ LANGUAGE plpgsql');
    }
};
