import { LucideIcon } from 'lucide-react';

export type Ability = 'view-roster' | 'manage-roster' | 'manage-master-data' | 'decide-requests' | 'submit-requests';

export interface Auth {
    user: User;
    can: Record<Ability, boolean>;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    badge?: number | null;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    locale: 'en' | 'de';
    translations: Record<string, string>;
    flash: { success: string | null };
    openRequests: number | null;
    /** false: only the admin signs in */
    staffLogin: boolean;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    role: 'admin' | 'doctor' | 'staff';
    locale: 'en' | 'de';
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
