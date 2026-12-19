<?php

declare(strict_types=1);

namespace App\Enums\Payment;

enum PaymentChannel: string
{
    case Qris = 'qris';
    case VaBca = 'va_bca';
    case VaMandiri = 'va_mandiri';
    case VaBri = 'va_bri';
    case VaBni = 'va_bni';
    case VaBsi = 'va_bsi';
    case VaPermata = 'va_permata';
    case EmoneyDana = 'ewallet_dana';
    case EmoneyOvo = 'ewallet_ovo';
    case EmoneyShopeepay = 'ewallet_shopeepay';

    public function label(): string
    {
        return match ($this) {
            self::Qris => 'QRIS',
            self::VaBca => 'BCA Virtual Account',
            self::VaMandiri => 'Mandiri Virtual Account',
            self::VaBri => 'BRI Virtual Account',
            self::VaBni => 'BNI Virtual Account',
            self::VaBsi => 'BSI Virtual Account',
            self::VaPermata => 'Permata Virtual Account',
            self::EmoneyDana => 'DANA',
            self::EmoneyOvo => 'OVO',
            self::EmoneyShopeepay => 'ShopeePay',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Qris => 'QRIS',
            self::VaBca => 'BCA',
            self::VaMandiri => 'Mandiri',
            self::VaBri => 'BRI',
            self::VaBni => 'BNI',
            self::VaBsi => 'BSI',
            self::VaPermata => 'Permata',
            self::EmoneyDana => 'DANA',
            self::EmoneyOvo => 'OVO',
            self::EmoneyShopeepay => 'ShopeePay',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Qris => 'qris',
            self::VaBca,
            self::VaMandiri,
            self::VaBri,
            self::VaBni,
            self::VaBsi,
            self::VaPermata => 'virtual_account',
            self::EmoneyDana,
            self::EmoneyOvo,
            self::EmoneyShopeepay => 'ewallet',
        };
    }

    public function groupLabel(): string
    {
        return match ($this->group()) {
            'qris' => 'QRIS (Scan Instan)',
            'ewallet' => 'Dompet Digital',
            default => 'Virtual Account Bank',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Qris => 'Scan lewat GoPay, OVO, DANA, ShopeePay, atau mobile banking apa saja',
            self::VaBca => 'Bayar lewat BCA Mobile, myBCA, atau ATM BCA',
            self::VaMandiri => 'Bayar lewat Livin\' by Mandiri atau ATM Mandiri',
            self::VaBri => 'Bayar lewat BRImo atau ATM BRI',
            self::VaBni => 'Bayar lewat wondr by BNI, BNI Mobile, atau ATM BNI',
            self::VaBsi => 'Bayar lewat BYOND / BSI Mobile atau ATM BSI',
            self::VaPermata => 'Bayar lewat PermataMobile X atau jaringan ATM Bersama',
            self::EmoneyDana => 'Bayar praktis langsung menggunakan saldo DANA',
            self::EmoneyOvo => 'Bayar praktis langsung menggunakan saldo OVO',
            self::EmoneyShopeepay => 'Bayar praktis langsung menggunakan saldo ShopeePay',
        };
    }

    /**
     * @return array{code: string, label: string, shortLabel: string, group: string, groupLabel: string, description: string}
     */
    public function toOptionArray(): array
    {
        return [
            'code' => $this->value,
            'label' => $this->label(),
            'shortLabel' => $this->shortLabel(),
            'group' => $this->group(),
            'groupLabel' => $this->groupLabel(),
            'description' => $this->description(),
        ];
    }

    public static function fromLabel(?string $label): ?self
    {
        if (! is_string($label) || trim($label) === '') {
            return null;
        }

        $normalized = strtolower(trim($label));

        foreach (self::cases() as $case) {
            if (strtolower($case->label()) === $normalized || $case->value === $normalized) {
                return $case;
            }
        }

        return null;
    }
}
