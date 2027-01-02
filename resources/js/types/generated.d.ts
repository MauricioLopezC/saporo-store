declare namespace App {
namespace Data {
namespace Branches {
export type BranchData = {
id: number,
name: string,
sale_prefix: string | null,
address: string,
phone: string | null,
is_active: boolean,
created_at: string | null,
};
}
namespace CashRegister {
export type CashMovementData = {
id: number,
type: App.Enums.CashMovementType,
type_label: string,
is_inflow: boolean,
payment_method: App.Enums.PaymentMethod,
payment_method_label: string,
amount: string,
description: string,
sale_id: number | null,
sale_number: string | null,
user?: App.Data.Shared.OptionData | null,
created_at: string | null,
};
export type CashRegisterData = {
id: number,
status: App.Enums.CashRegisterStatus,
status_label: string,
opening_amount: string,
expected_closing_amount: string | null,
actual_closing_amount: string | null,
difference: string | null,
opened_at: string | null,
closed_at: string | null,
notes: string | null,
branch?: App.Data.Shared.OptionData | null,
opened_by?: App.Data.Shared.OptionData | null,
closed_by?: App.Data.Shared.OptionData | null,
movements?: App.Data.CashRegister.CashMovementData[],
summary: App.Data.CashRegister.CashRegisterSummaryData | null,
};
export type CashRegisterMethodTotalData = {
payment_method: App.Enums.PaymentMethod,
payment_method_label: string,
total: string,
};
export type CashRegisterSummaryData = {
opening_amount: string,
expected_cash: string,
total_sales: string,
total_refunds: string,
total_incomes: string,
total_expenses: string,
total_withdrawals: string,
totals_by_method: App.Data.CashRegister.CashRegisterMethodTotalData[],
};
}
namespace Catalog {
export type BulkPricePreviewItemData = {
product_id: number,
sku: string,
name: string,
current_price: string,
new_price: string,
price_diff: string,
current_cost: string | null,
new_cost: string | null,
cost_diff: string | null,
};
export type CategoryData = {
id: number,
name: string,
description: string | null,
is_active: boolean,
products_count?: number,
};
export type PriceChangeData = {
id: number,
product_id: number,
user_id: number | null,
previous_price: string,
new_price: string,
previous_cost: string | null,
new_cost: string | null,
percentage: string | null,
reason: string | null,
batch_id: string | null,
created_at: string | null,
user?: App.Data.Shared.OptionData | null,
};
export type ProductData = {
id: number,
sku: string,
barcode: string | null,
name: string,
description: string | null,
price: string,
cost: string | null,
unit: App.Enums.ProductUnit,
category_id: number,
supplier_id: number | null,
is_active: boolean,
created_at: string | null,
category?: App.Data.Shared.OptionData | null,
supplier?: App.Data.Shared.OptionData | null,
};
}
namespace Customers {
export type CustomerData = {
id: number,
name: string,
email: string,
phone: string,
address: string | null,
is_active: boolean,
created_at: string | null,
updated_at: string | null,
};
}
namespace Dashboard {
export type DashboardKpisData = {
ventas_hoy: number,
ventas_mes: number,
ticket_promedio: number,
stock_bajo_count: number,
};
export type DashboardMetricsData = {
kpis: App.Data.Dashboard.DashboardKpisData,
ventas_por_dia: App.Data.Dashboard.SalesByDayData[],
top_productos: App.Data.Dashboard.TopProductData[],
ventas_por_categoria: App.Data.Dashboard.SalesByCategoryData[],
ultimas_ventas: App.Data.Dashboard.RecentSaleData[],
alertas_stock: App.Data.Dashboard.LowStockAlertData[],
};
export type LowStockAlertData = {
product_id: number,
branch_id: number,
supplier_id: number | null,
supplier_name: string | null,
sku: string,
name: string,
branch: string,
stock: number,
min_stock: number,
};
export type RecentSaleData = {
id: number,
sale_number: string,
customer: string,
status: App.Enums.SaleStatus,
status_label: string,
total: number,
created_at: string,
};
export type SalesByCategoryData = {
name: string,
total: number,
};
export type SalesByDayData = {
fecha: string,
total: number,
};
export type TopProductData = {
name: string,
total_vendido: number,
total_facturado: number,
};
}
namespace Inventory {
export type ProductStockData = {
id: number,
stock: number,
min_stock: number,
location: string | null,
product: App.Data.Shared.ProductOptionData,
branch: App.Data.Shared.OptionData,
};
export type StockMovementData = {
id: number,
type: App.Enums.StockMovementType,
quantity: string,
delta: number,
previous_stock: number,
current_stock: number,
reason: string | null,
reason_code: App.Enums.StockMovementReason | null,
reason_code_label: string | null,
reference_type: string | null,
reference_id: number | null,
reference_label: string | null,
reference_url: string | null,
created_at: string | null,
product: App.Data.Shared.ProductOptionData,
branch: App.Data.Shared.OptionData,
user: App.Data.Shared.OptionData,
};
export type StockTransferData = {
id: number,
transfer_number: string,
notes: string | null,
created_at: string | null,
from_branch: App.Data.Shared.OptionData,
to_branch: App.Data.Shared.OptionData,
user: App.Data.Shared.OptionData,
items_count: number,
items: App.Data.Inventory.StockTransferItemData[] | null,
};
export type StockTransferItemData = {
id: number,
quantity: number,
product: App.Data.Shared.ProductOptionData,
};
}
namespace Purchases {
export type LowStockSupplierGroupData = {
branch_id: number,
branch_name: string,
supplier_id: number,
supplier_name: string,
items_count: number,
};
export type PurchaseData = {
id: number,
purchase_number: string,
status: App.Enums.PurchaseStatus,
status_label: string,
invoice_number: string | null,
total: string,
notes: string | null,
received_at: string | null,
created_at: string | null,
branch?: App.Data.Shared.OptionData | null,
supplier?: App.Data.Shared.OptionData | null,
user?: App.Data.Shared.OptionData | null,
items?: App.Data.Purchases.PurchaseItemData[],
};
export type PurchaseDraftItemData = {
product_id: number,
sku: string,
name: string,
quantity: number,
unit_cost: string,
current_stock: number | null,
min_stock: number | null,
};
export type PurchaseItemData = {
id: number,
product_id: number,
quantity: string,
unit_cost: string,
subtotal: string,
product: App.Data.Shared.ProductOptionData,
};
}
namespace Sales {
export type SaleData = {
id: number,
sale_number: string,
status: App.Enums.SaleStatus,
subtotal: string,
discount: string,
tax: string,
total: string,
notes: string | null,
created_at: string | null,
branch?: App.Data.Shared.OptionData | null,
customer?: App.Data.Shared.OptionData | null,
user?: App.Data.Shared.OptionData | null,
items?: App.Data.Sales.SaleItemData[],
payments?: App.Data.Sales.SalePaymentData[],
};
export type SaleItemData = {
id: number,
quantity: string,
unit_price: string,
discount: string,
subtotal: string,
product: App.Data.Shared.ProductOptionData,
};
export type SalePaymentData = {
id: number,
payment_method: App.Enums.PaymentMethod,
payment_method_label: string,
amount: string,
amount_tendered: string | null,
change_amount: string | null,
reference: string | null,
};
export type SaleProductOptionData = {
id: number,
name: string,
sku: string,
barcode: string | null,
price: string,
unit: App.Enums.ProductUnit,
available_stock: number | null,
location: string | null,
cost: string | null,
};
}
namespace Shared {
export type BulkOperationResultData = {
dry_run: boolean,
summary: {
total: number,
to_create?: number,
to_update?: number,
created?: number,
updated?: number,
unchanged: number,
errors: number,
},
items: {
index: number,
status: unknown,
match_by: string | null,
identifier: string | null,
entity_id?: number | null,
changes: Record<string, any>,
errors: string[],
warnings: string[],
}[],
meta: Record<string, any>,
};
export type EnumOptionData = {
value: string,
label: string,
};
export type OptionData = {
id: number,
name: string,
};
export type ProductOptionData = {
id: number,
name: string,
sku: string,
};
}
namespace Suppliers {
export type SupplierData = {
id: number,
name: string,
contact_name: string | null,
email: string | null,
phone: string | null,
address: string | null,
is_active: boolean,
};
}
namespace Users {
export type UserData = {
id: number,
name: string,
email: string,
role: App.Enums.UserRole,
default_branch_id: number | null,
default_branch?: App.Data.Shared.OptionData | null,
email_verified_at: string | null,
created_at: string | null,
updated_at: string | null,
};
}
}
namespace Enums {
export type CashMovementType = 'SALE' | 'SALE_REFUND' | 'INCOME' | 'EXPENSE' | 'WITHDRAWAL';
export type CashRegisterStatus = 'OPEN' | 'CLOSED';
export type PaymentMethod = 'CASH' | 'DEBIT_CARD' | 'CREDIT_CARD' | 'BANK_TRANSFER' | 'OTHER';
export type ProductUnit = 'unidad' | 'kg' | 'g' | 'm' | 'm2' | 'l' | 'ml' | 'caja' | 'docena' | 'par';
export type PurchaseStatus = 'DRAFT' | 'ORDERED' | 'RECEIVED' | 'CANCELLED';
export type SaleStatus = 'PENDING' | 'COMPLETED' | 'CANCELLED';
export type StockMovementReason = 'INITIAL_STOCK' | 'PURCHASE' | 'SALE' | 'SALE_REVERSAL' | 'CUSTOMER_RETURN' | 'DAMAGE_LOSS' | 'EXPIRED' | 'INTERNAL_USE' | 'PHYSICAL_COUNT' | 'TRANSFER' | 'OTHER';
export type StockMovementType = 'IN' | 'OUT' | 'ADJUSTMENT' | 'TRANSFER_OUT' | 'TRANSFER_IN';
export type UserRole = 'admin' | 'employee';
}
}
declare namespace Illuminate {
export type CursorPaginator<TKey, TValue> = {
data: TKey extends string ? Record<TKey, TValue> : TValue[],
links: {
url: string | null,
label: string,
active: boolean,
}[],
meta: {
path: string,
per_page: number,
next_cursor: string | null,
next_page_url: string | null,
prev_cursor: string | null,
prev_page_url: string | null,
},
};
export type CursorPaginatorInterface<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
export type LengthAwarePaginator<TKey, TValue> = {
data: TKey extends string ? Record<TKey, TValue> : TValue[],
links: {
url: string | null,
label: string,
active: boolean,
}[],
meta: {
total: number,
current_page: number,
first_page_url: string,
from: number | null,
last_page: number,
last_page_url: string,
next_page_url: string | null,
path: string,
per_page: number,
prev_page_url: string | null,
to: number | null,
},
};
export type LengthAwarePaginatorInterface<TKey, TValue> = Illuminate.LengthAwarePaginator<TKey, TValue>;
}
declare namespace Spatie {
namespace LaravelData {
export type CursorPaginatedDataCollection<TKey, TValue> = Illuminate.CursorPaginator<TKey, TValue>;
export type PaginatedDataCollection<TKey, TValue> = Illuminate.LengthAwarePaginator<TKey, TValue>;
}
}
