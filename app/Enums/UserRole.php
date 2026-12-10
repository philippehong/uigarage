<?php

/**
 * UserRole
 *
 * Who a person is on UI Garage. Members use the public site; Editors and
 * Admins also use the Filament admin to review captured pages.
 *
 * Table of Contents:
 * ---------------------------------------------------------
 * 1. Cases            - member, editor, admin
 * 2. canUseAdmin()    - true for the roles allowed into /admin
 * 3. label()          - human name shown in the admin
 * ---------------------------------------------------------
 *
 * @see App\Models\User                         - casts its `role` column to this enum
 * @see App\Providers\Filament\AdminPanelProvider - the panel these roles open
 */

namespace App\Enums;

enum UserRole: string
{
    // ──────────────────────────────────────────────
    // 1. Cases
    // ──────────────────────────────────────────────
    // The string values are what the database stores, so never rename them.
    case Member = 'member';
    case Editor = 'editor';
    case Admin = 'admin';

    // ──────────────────────────────────────────────
    // 2. canUseAdmin()
    // ──────────────────────────────────────────────
    // Editors approve screenshots, Admins do everything. Members never see
    // the admin, so a normal sign-up cannot reach the review queue.
    public function canUseAdmin(): bool
    {
        return $this === self::Editor || $this === self::Admin;
    }

    // ──────────────────────────────────────────────
    // 3. label()
    // ──────────────────────────────────────────────
    public function label(): string
    {
        return match ($this) {
            self::Member => 'Member',
            self::Editor => 'Editor',
            self::Admin => 'Admin',
        };
    }
}
