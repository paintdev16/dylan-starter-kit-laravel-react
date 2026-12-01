import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function StatCard({
    label,
    value,
    detail,
    icon: Icon,
    valueClassName,
    children,
}: {
    label: string;
    value?: ReactNode;
    detail?: ReactNode;
    icon?: LucideIcon;
    valueClassName?: string;
    children?: ReactNode;
}) {
    return (
        <div className="rounded-2xl border border-state-secondary-border bg-card p-5 shadow-sm">
            <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    {label}
                </span>
                {Icon && (
                    <Icon
                        className="size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                )}
            </div>
            {value !== undefined && (
                <div
                    className={cn(
                        'mt-2.5 text-2xl font-semibold text-foreground sm:text-3xl',
                        valueClassName,
                    )}
                >
                    {value}
                </div>
            )}
            {children}
            {detail && (
                <p className="mt-1.5 text-xs text-muted-foreground">{detail}</p>
            )}
        </div>
    );
}
