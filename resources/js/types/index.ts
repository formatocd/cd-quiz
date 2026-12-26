import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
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
}

export type LocaleCode = 'es' | 'en' | 'it' | 'fr' | 'de';

export type UserRole = 'superadmin' | 'creator';

export interface RealtimeConfig {
    driver: 'polling' | 'reverb' | 'pusher';
    polling_interval_ms: number;
}

export interface FeatureFlags {
    smtp_enabled: boolean;
    oauth_google: boolean;
    oauth_github: boolean;
}

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    locale: LocaleCode;
    supported_locales: Record<LocaleCode, string>;
    translations: Record<string, string>;
    realtime: RealtimeConfig;
    features: FeatureFlags;
    flash: FlashMessages;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    role?: UserRole;
    locale?: LocaleCode;
    is_active?: boolean;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}
