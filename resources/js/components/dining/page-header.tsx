import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

export function DiningPageHeader({
    icon: Icon,
    eyebrow,
    title,
    description,
    badges,
    actions,
}: {
    icon: LucideIcon;
    eyebrow?: string;
    title: string;
    description?: ReactNode;
    badges?: ReactNode;
    actions?: ReactNode;
}) {
    return (
        <header className="rounded-2xl border border-state-primary-border bg-gradient-to-br from-state-primary via-card to-selected p-6 shadow-sm sm:p-8">
            <div className="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                <div className="flex items-start gap-4">
                    <span className="flex size-11 shrink-0 items-center justify-center rounded-xl border border-state-primary-border bg-primary text-primary-foreground shadow-xs">
                        <Icon className="size-5" aria-hidden="true" />
                    </span>
                    <div className="min-w-0 space-y-1.5">
                        {(eyebrow || badges) && (
                            <div className="flex flex-wrap items-center gap-2">
                                {eyebrow && (
                                    <p className="text-xs font-semibold tracking-wider text-primary uppercase">
                                        {eyebrow}
                                    </p>
                                )}
                                {badges}
                            </div>
                        )}
                        <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                            {title}
                        </h1>
                        {description && (
                            <p className="max-w-2xl text-sm text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </div>
                </div>
                {actions && (
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
                    </div>
                )}
            </div>
        </header>
    );
}
