export type ReceiptPrintFormat = 'thermal' | 'a4';

const statusLabel: Record<string, string> = {
    COMPLETED: 'Completada',
    PENDING: 'Pendiente',
    CANCELLED: 'Cancelada',
};

export default function SaleReceiptPrint({
    sale,
    branch,
    format,
}: {
    sale: App.Data.Sales.SaleData;
    branch: App.Data.Branches.BranchData | null;
    format: ReceiptPrintFormat;
}) {
    const items = sale.items ?? [];
    const payments = sale.payments ?? [];

    const formattedDate = sale.created_at
        ? new Date(sale.created_at).toLocaleString('es', {
              day: '2-digit',
              month: '2-digit',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';

    if (format === 'thermal') {
        return (
            <div className="sale-receipt-print hidden bg-white text-black print:block">
                <style>{`@media print { @page { size: 80mm auto; margin: 3mm; } }`}</style>
                <div className="mx-auto w-[74mm] font-mono text-[11px] leading-snug">
                    <div className="border-b border-dashed border-black pb-2 text-center">
                        <p className="text-sm font-bold uppercase">
                            {branch?.name ?? sale.branch?.name ?? 'Sucursal'}
                        </p>
                        {branch?.address && <p>{branch.address}</p>}
                        {branch?.phone && <p>Tel: {branch.phone}</p>}
                    </div>

                    <div className="space-y-0.5 border-b border-dashed border-black py-2">
                        <div className="flex justify-between">
                            <span>Comprobante:</span>
                            <span className="font-bold">
                                {sale.sale_number}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span>Fecha:</span>
                            <span>{formattedDate}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Estado:</span>
                            <span>
                                {statusLabel[sale.status] ?? sale.status}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span>Cliente:</span>
                            <span className="max-w-[44mm] truncate text-right">
                                {sale.customer?.name ?? 'Consumidor final'}
                            </span>
                        </div>
                        {sale.user?.name && (
                            <div className="flex justify-between">
                                <span>Vendedor:</span>
                                <span className="max-w-[44mm] truncate text-right">
                                    {sale.user.name}
                                </span>
                            </div>
                        )}
                    </div>

                    <div className="space-y-1.5 border-b border-dashed border-black py-2">
                        <div className="flex justify-between font-bold">
                            <span>Descripción</span>
                            <span>Importe</span>
                        </div>
                        {items.map((item) => (
                            <div key={item.id} className="space-y-0.5">
                                <p className="font-medium">
                                    {item.product.name}
                                </p>
                                <div className="flex justify-between">
                                    <span>
                                        {Number(item.quantity).toLocaleString(
                                            'es',
                                        )}{' '}
                                        x ${Number(item.unit_price).toFixed(2)}
                                        {Number(item.discount) > 0 &&
                                            ` (-$${Number(item.discount).toFixed(2)})`}
                                    </span>
                                    <span className="font-medium">
                                        ${Number(item.subtotal).toFixed(2)}
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="space-y-0.5 border-b border-dashed border-black py-2">
                        <div className="flex justify-between">
                            <span>Subtotal:</span>
                            <span>${Number(sale.subtotal).toFixed(2)}</span>
                        </div>
                        {Number(sale.discount) > 0 && (
                            <div className="flex justify-between">
                                <span>Descuento:</span>
                                <span>
                                    -${Number(sale.discount).toFixed(2)}
                                </span>
                            </div>
                        )}
                        {Number(sale.tax) > 0 && (
                            <div className="flex justify-between">
                                <span>Impuesto:</span>
                                <span>${Number(sale.tax).toFixed(2)}</span>
                            </div>
                        )}
                        <div className="flex justify-between pt-1 text-sm font-bold">
                            <span>TOTAL:</span>
                            <span>${Number(sale.total).toFixed(2)}</span>
                        </div>
                    </div>

                    {payments.length > 0 && (
                        <div className="space-y-1 border-b border-dashed border-black py-2">
                            <p className="font-bold">Medios de pago</p>
                            {payments.map((payment) => (
                                <div key={payment.id} className="space-y-0.5">
                                    <div className="flex justify-between">
                                        <span>
                                            {payment.payment_method_label}
                                        </span>
                                        <span>
                                            ${Number(payment.amount).toFixed(2)}
                                        </span>
                                    </div>
                                    {payment.payment_method === 'CASH' &&
                                        payment.amount_tendered !== null && (
                                            <div className="flex justify-between text-[10px]">
                                                <span>
                                                    Recibido: $
                                                    {Number(
                                                        payment.amount_tendered,
                                                    ).toFixed(2)}
                                                </span>
                                                {payment.change_amount !==
                                                    null && (
                                                    <span>
                                                        Vuelto: $
                                                        {Number(
                                                            payment.change_amount,
                                                        ).toFixed(2)}
                                                    </span>
                                                )}
                                            </div>
                                        )}
                                    {payment.reference && (
                                        <p className="text-[10px]">
                                            Ref: {payment.reference}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}

                    {sale.notes && (
                        <div className="border-b border-dashed border-black py-2">
                            <p className="font-bold">Notas:</p>
                            <p>{sale.notes}</p>
                        </div>
                    )}

                    <div className="pt-3 text-center">
                        <p className="font-medium">¡Gracias por su compra!</p>
                        <p className="text-[10px]">
                            Comprobante no válido como factura fiscal
                        </p>
                    </div>
                </div>
            </div>
        );
    }

    return (
        <div className="sale-receipt-print hidden bg-white text-black print:block">
            <style>{`@media print { @page { size: A4 portrait; margin: 14mm; } }`}</style>
            <div className="mx-auto max-w-[182mm] space-y-6 text-sm">
                <div className="flex items-start justify-between border-b border-black pb-4">
                    <div>
                        <h1 className="text-xl font-bold">
                            {branch?.name ?? sale.branch?.name ?? 'Sucursal'}
                        </h1>
                        {branch?.address && (
                            <p className="text-xs text-neutral-700">
                                {branch.address}
                            </p>
                        )}
                        {branch?.phone && (
                            <p className="text-xs text-neutral-700">
                                Tel: {branch.phone}
                            </p>
                        )}
                    </div>
                    <div className="text-right">
                        <p className="text-xs font-semibold tracking-wide text-neutral-600 uppercase">
                            Comprobante de venta
                        </p>
                        <p className="font-mono text-lg font-bold">
                            {sale.sale_number}
                        </p>
                        <p className="text-xs text-neutral-700">
                            {formattedDate}
                        </p>
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-4 rounded border border-neutral-300 p-3 text-xs">
                    <div>
                        <span className="text-neutral-600">Cliente: </span>
                        <span className="font-semibold">
                            {sale.customer?.name ?? 'Consumidor final'}
                        </span>
                    </div>
                    <div>
                        <span className="text-neutral-600">Estado: </span>
                        <span className="font-semibold">
                            {statusLabel[sale.status] ?? sale.status}
                        </span>
                    </div>
                    <div>
                        <span className="text-neutral-600">Vendedor: </span>
                        <span className="font-semibold">
                            {sale.user?.name ?? '—'}
                        </span>
                    </div>
                    {sale.notes && (
                        <div>
                            <span className="text-neutral-600">Notas: </span>
                            <span className="font-medium">{sale.notes}</span>
                        </div>
                    )}
                </div>

                <table className="w-full border-collapse text-xs">
                    <thead>
                        <tr className="border-b border-black text-left">
                            <th className="py-2 pr-2 font-semibold">SKU</th>
                            <th className="py-2 pr-2 font-semibold">
                                Producto
                            </th>
                            <th className="py-2 pr-2 text-right font-semibold">
                                Cant.
                            </th>
                            <th className="py-2 pr-2 text-right font-semibold">
                                Precio unit.
                            </th>
                            <th className="py-2 pr-2 text-right font-semibold">
                                Desc.
                            </th>
                            <th className="py-2 text-right font-semibold">
                                Subtotal
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-neutral-200">
                        {items.map((item) => (
                            <tr key={item.id}>
                                <td className="py-2 pr-2 font-mono text-neutral-700">
                                    {item.product.sku}
                                </td>
                                <td className="py-2 pr-2 font-medium">
                                    {item.product.name}
                                </td>
                                <td className="py-2 pr-2 text-right tabular-nums">
                                    {Number(item.quantity).toLocaleString('es')}
                                </td>
                                <td className="py-2 pr-2 text-right tabular-nums">
                                    ${Number(item.unit_price).toFixed(2)}
                                </td>
                                <td className="py-2 pr-2 text-right tabular-nums">
                                    {Number(item.discount) > 0
                                        ? `-$${Number(item.discount).toFixed(2)}`
                                        : '—'}
                                </td>
                                <td className="py-2 text-right font-semibold tabular-nums">
                                    ${Number(item.subtotal).toFixed(2)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>

                <div className="flex items-start justify-between gap-6 border-t border-black pt-4">
                    <div className="flex-1 space-y-1 text-xs">
                        {payments.length > 0 && (
                            <>
                                <p className="font-semibold tracking-wide text-neutral-700 uppercase">
                                    Medios de pago
                                </p>
                                {payments.map((payment) => (
                                    <div
                                        key={payment.id}
                                        className="flex justify-between gap-4 border-b border-neutral-200 py-1"
                                    >
                                        <span>
                                            <strong>
                                                {payment.payment_method_label}
                                            </strong>
                                            {payment.payment_method ===
                                                'CASH' &&
                                                payment.amount_tendered !==
                                                    null &&
                                                ` (Recibido: $${Number(payment.amount_tendered).toFixed(2)}${
                                                    payment.change_amount !==
                                                    null
                                                        ? ` · Vuelto: $${Number(payment.change_amount).toFixed(2)}`
                                                        : ''
                                                })`}
                                            {payment.reference &&
                                                ` · Ref: ${payment.reference}`}
                                        </span>
                                        <span className="font-medium tabular-nums">
                                            ${Number(payment.amount).toFixed(2)}
                                        </span>
                                    </div>
                                ))}
                            </>
                        )}
                    </div>

                    <div className="w-56 space-y-1 text-xs">
                        <div className="flex justify-between">
                            <span className="text-neutral-600">Subtotal</span>
                            <span className="tabular-nums">
                                ${Number(sale.subtotal).toFixed(2)}
                            </span>
                        </div>
                        {Number(sale.discount) > 0 && (
                            <div className="flex justify-between">
                                <span className="text-neutral-600">
                                    Descuento
                                </span>
                                <span className="tabular-nums">
                                    -${Number(sale.discount).toFixed(2)}
                                </span>
                            </div>
                        )}
                        {Number(sale.tax) > 0 && (
                            <div className="flex justify-between">
                                <span className="text-neutral-600">
                                    Impuesto
                                </span>
                                <span className="tabular-nums">
                                    ${Number(sale.tax).toFixed(2)}
                                </span>
                            </div>
                        )}
                        <div className="flex justify-between border-t border-black pt-2 text-base font-bold">
                            <span>Total</span>
                            <span className="tabular-nums">
                                ${Number(sale.total).toFixed(2)}
                            </span>
                        </div>
                    </div>
                </div>

                <div className="border-t border-neutral-300 pt-3 text-center text-xs text-neutral-600">
                    <p className="font-medium text-black">
                        ¡Gracias por su compra!
                    </p>
                    <p>Comprobante interno no válido como factura fiscal.</p>
                </div>
            </div>
        </div>
    );
}
