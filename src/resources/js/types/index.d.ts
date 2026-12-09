import type { PageProps } from "@inertiajs/core";

export interface AdminUser {
    id: number;
    name: string;
    email: string;
    role: "system_admin" | "facility_admin";
}

export interface SharedProps extends PageProps {
    kpiEnabled: boolean;
    dayUseEnabled: boolean;
    auth: {
        admin: AdminUser | null;
    };
    flash: {
        message?: string;
        error?: string;
        warning?: string;
    };
    images?: Record<
        string,
        {
            url: string;
            srcSet?: string | null;
            sizes?: string | null;
        }
    >;
}
