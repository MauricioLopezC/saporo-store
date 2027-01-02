<?php

namespace App\Enums;

enum StockMovementReason: string
{
    case InitialStock = 'INITIAL_STOCK';
    case Purchase = 'PURCHASE';
    case Sale = 'SALE';
    case SaleReversal = 'SALE_REVERSAL';
    case CustomerReturn = 'CUSTOMER_RETURN';
    case DamageLoss = 'DAMAGE_LOSS';
    case Expired = 'EXPIRED';
    case InternalUse = 'INTERNAL_USE';
    case PhysicalCount = 'PHYSICAL_COUNT';
    case Transfer = 'TRANSFER';
    case Other = 'OTHER';

    public function label(): string
    {
        return match ($this) {
            self::InitialStock => 'Stock inicial',
            self::Purchase => 'Recepción de compra',
            self::Sale => 'Venta',
            self::SaleReversal => 'Anulación de venta',
            self::CustomerReturn => 'Devolución de cliente',
            self::DamageLoss => 'Rotura / Defecto / Merma',
            self::Expired => 'Vencimiento',
            self::InternalUse => 'Consumo interno',
            self::PhysicalCount => 'Conteo físico / Inventario',
            self::Transfer => 'Transferencia entre sucursales',
            self::Other => 'Otro',
        };
    }

    /**
     * @return array<int, self>
     */
    public static function forMovementType(StockMovementType $type): array
    {
        return match ($type) {
            StockMovementType::In => [
                self::InitialStock,
                self::CustomerReturn,
                self::Purchase,
                self::Other,
            ],
            StockMovementType::Out => [
                self::DamageLoss,
                self::Expired,
                self::InternalUse,
                self::Other,
            ],
            StockMovementType::Adjustment => [
                self::PhysicalCount,
                self::Other,
            ],
            StockMovementType::TransferOut, StockMovementType::TransferIn => [
                self::Transfer,
            ],
        };
    }
}
