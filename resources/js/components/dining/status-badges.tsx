import {
    CircleCheck,
    CircleX,
    Fingerprint,
    Lock,
    LockOpen,
    ScanLine,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { formatCents, MEAL_LABELS, MENU_TYPE_LABELS } from '@/lib/dining';
import { cn } from '@/lib/utils';

export function CashStatusBadge({
    open,
    sessionId,
}: {
    open: boolean;
    sessionId?: number;
}) {
    return (
        <Badge
            variant="outline"
            className={cn(
                'gap-1.5',
                open
                    ? 'border-success-border bg-success-surface text-success'
                    : 'border-warning-border bg-warning-surface text-warning',
            )}
        >
            {open ? (
                <LockOpen className="size-3" aria-hidden="true" />
            ) : (
                <Lock className="size-3" aria-hidden="true" />
            )}
            {open
                ? sessionId
                    ? `Turno #${sessionId} abierto`
                    : 'Caja abierta'
                : 'Caja cerrada'}
        </Badge>
    );
}

export function PensionerStatusBadge({ active }: { active: boolean }) {
    return (
        <Badge
            variant="outline"
            className={cn(
                'gap-1',
                active
                    ? 'border-success-border bg-success-surface text-success'
                    : 'border-warning-border bg-warning-surface text-warning',
            )}
        >
            {active ? (
                <CircleCheck className="size-3" aria-hidden="true" />
            ) : (
                <CircleX className="size-3" aria-hidden="true" />
            )}
            {active ? 'Activo' : 'Inactivo'}
        </Badge>
    );
}

export function FingerprintStatusBadge({
    enrolled,
    verbose = false,
}: {
    enrolled: boolean;
    verbose?: boolean;
}) {
    return (
        <Badge
            variant="outline"
            className={cn(
                'gap-1',
                enrolled
                    ? 'border-info-border bg-info-surface text-info'
                    : 'border-state-secondary-border text-muted-foreground',
            )}
        >
            {enrolled ? (
                <Fingerprint className="size-3" aria-hidden="true" />
            ) : (
                <ScanLine className="size-3" aria-hidden="true" />
            )}
            {enrolled ? (verbose ? 'Huella enrolada' : 'Huella') : 'Sin huella'}
        </Badge>
    );
}

export function BalanceAmount({
    cents,
    className,
}: {
    cents: number | null | undefined;
    className?: string;
}) {
    const value = cents ?? 0;

    return (
        <span
            className={cn(
                'font-mono font-semibold',
                value < 0
                    ? 'text-destructive dark:text-destructive-foreground'
                    : value > 0
                      ? 'text-success'
                      : 'text-muted-foreground',
                className,
            )}
        >
            {formatCents(value)}
        </span>
    );
}

export type ConsumptionLine = {
    meal: string;
    menu_type: string;
    portions: number;
    unit_price_cents: number;
    subtotal_cents: number;
};

export function ConsumptionItemsList({
    items,
    showSubtotal = false,
}: {
    items: ConsumptionLine[];
    showSubtotal?: boolean;
}) {
    return (
        <>
            {items.map((item, idx) => (
                <div key={idx}>
                    {item.portions}× {MEAL_LABELS[item.meal] ?? item.meal} (
                    {MENU_TYPE_LABELS[item.menu_type] ?? item.menu_type})
                    {showSubtotal
                        ? ` · ${formatCents(item.subtotal_cents)}`
                        : ''}
                </div>
            ))}
        </>
    );
}
