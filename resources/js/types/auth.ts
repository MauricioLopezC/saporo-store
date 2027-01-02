export type User = App.Data.Users.UserData & {
    avatar?: string;
    two_factor_enabled?: boolean;
};

export type Permissions = {
    viewProductCost: boolean;
    manageProducts: boolean;
    bulkUpdatePrices: boolean;
    manageCategories: boolean;
    manageSuppliers: boolean;
    manageBranches: boolean;
    manageUsers: boolean;
    managePurchases: boolean;
    manageProductStock: boolean;
    createStockMovements: boolean;
    adjustStock: boolean;
    createStockTransfers: boolean;
    cancelOrDeleteCompletedSales: boolean;
    closeCashRegister: boolean;
};

export type Auth = {
    user: User;
    can: Permissions | null;
};

export type TwoFactorSetupData = {
    svg: string;
    url: string;
};

export type TwoFactorSecretKey = {
    secretKey: string;
};
