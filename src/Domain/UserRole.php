<?php

declare(strict_types=1);

namespace App\Domain;

enum UserRole: string
{
    case Customer = 'customer';
    case Owner = 'owner';
    case Manager = 'manager';
    case Packer = 'packer';

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Client',
            self::Owner => 'Propriétaire',
            self::Manager => 'Gérant',
            self::Packer => 'Préparateur',
        };
    }

    public function isAdmin(): bool
    {
        return $this !== self::Customer;
    }

    public function canManageCatalog(): bool
    {
        return in_array($this, [self::Owner, self::Manager], true);
    }

    public function canManageSettings(): bool
    {
        return $this === self::Owner;
    }
}
