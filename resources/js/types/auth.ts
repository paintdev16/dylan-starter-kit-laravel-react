export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type DiningPermissions = {
    canViewPensioners: boolean;
    canCreatePensioners: boolean;
    canUpdatePensioners: boolean;
    canEnrollBiometrics: boolean;
    canRegisterAttendance: boolean;
    canUseIdentification: boolean;
    canViewConsumptions: boolean;
    canViewPayments: boolean;
    canViewAttendances: boolean;
    canViewCash: boolean;
    canOperateCash: boolean;
    canManageCash: boolean;
    canViewReports: boolean;
    canManageSettings: boolean;
};

export type Auth = {
    user: User;
    canManageAccess: boolean;
    dining: DiningPermissions;
};
