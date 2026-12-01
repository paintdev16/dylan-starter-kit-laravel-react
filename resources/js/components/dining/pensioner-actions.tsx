import { Link, router } from '@inertiajs/react';
import {
    Eye,
    Fingerprint,
    Pencil,
    Power,
    PowerOff,
    ScanLine,
} from 'lucide-react';
import {
    fingerprint as updateFingerprint,
    status as updateStatus,
} from '@/actions/App/Http/Controllers/Web/Dining/PensionerController';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import { show as pensionerShow } from '@/routes/dining/pensioners';

export type PensionerActionTarget = {
    id: number;
    active: boolean;
    fingerprint_enrolled?: boolean;
};

function IconActionTooltip({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>{children}</TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}

export function PensionerActionButtons({
    pensioner,
    canUpdate,
    canEnrollBiometrics,
    onEdit,
    showViewLink = false,
    variant = 'icon',
}: {
    pensioner: PensionerActionTarget;
    canUpdate: boolean;
    canEnrollBiometrics: boolean;
    onEdit?: () => void;
    showViewLink?: boolean;
    variant?: 'icon' | 'labeled';
}) {
    function toggleStatus() {
        router.patch(
            updateStatus.url(pensioner.id),
            { active: !pensioner.active },
            { preserveScroll: true },
        );
    }

    function toggleFingerprint() {
        router.patch(
            updateFingerprint.url(pensioner.id),
            { fingerprint_enrolled: !pensioner.fingerprint_enrolled },
            { preserveScroll: true },
        );
    }

    const statusLabel = pensioner.active
        ? 'Desactivar pensionista'
        : 'Activar pensionista';
    const fingerprintLabel = pensioner.fingerprint_enrolled
        ? 'Quitar huella registrada'
        : 'Registrar huella biométrica';

    const statusClassName = pensioner.active
        ? 'bg-success-surface/70 text-success hover:bg-success-surface hover:text-success'
        : 'text-warning hover:bg-warning-surface hover:text-warning';

    const fingerprintClassName = pensioner.fingerprint_enrolled
        ? 'bg-info-surface/70 text-info hover:bg-info-surface hover:text-info'
        : 'text-muted-foreground hover:bg-state-primary hover:text-foreground';

    if (variant === 'labeled') {
        return (
            <div className="flex flex-wrap gap-2">
                {canUpdate && onEdit && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={onEdit}
                    >
                        <Pencil className="size-4" />
                        Editar ficha
                    </Button>
                )}
                {canUpdate && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={toggleStatus}
                        className={cn(
                            pensioner.active
                                ? 'border-warning-border text-warning hover:bg-warning-surface hover:text-warning'
                                : 'border-success-border text-success hover:bg-success-surface hover:text-success',
                        )}
                    >
                        {pensioner.active ? (
                            <PowerOff className="size-4" />
                        ) : (
                            <Power className="size-4" />
                        )}
                        {pensioner.active ? 'Desactivar' : 'Activar'}
                    </Button>
                )}
                {canEnrollBiometrics &&
                    pensioner.fingerprint_enrolled !== undefined && (
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={toggleFingerprint}
                            className={cn(
                                pensioner.fingerprint_enrolled
                                    ? 'border-info-border bg-info-surface/70 text-info hover:bg-info-surface hover:text-info'
                                    : 'text-muted-foreground hover:bg-state-primary hover:text-foreground',
                            )}
                        >
                            {pensioner.fingerprint_enrolled ? (
                                <Fingerprint className="size-4" />
                            ) : (
                                <ScanLine className="size-4" />
                            )}
                            {pensioner.fingerprint_enrolled
                                ? 'Quitar huella'
                                : 'Registrar huella'}
                        </Button>
                    )}
            </div>
        );
    }

    return (
        <div className="flex justify-end gap-1">
            {showViewLink && (
                <IconActionTooltip label="Ver ficha">
                    <Button
                        variant="ghost"
                        size="icon"
                        asChild
                        aria-label="Ver ficha"
                    >
                        <Link href={pensionerShow(pensioner.id)}>
                            <Eye className="size-4" />
                        </Link>
                    </Button>
                </IconActionTooltip>
            )}
            {canUpdate && onEdit && (
                <IconActionTooltip label="Editar ficha">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Editar ficha"
                        onClick={onEdit}
                    >
                        <Pencil className="size-4" />
                    </Button>
                </IconActionTooltip>
            )}
            {canUpdate && (
                <IconActionTooltip label={statusLabel}>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label={statusLabel}
                        className={statusClassName}
                        onClick={toggleStatus}
                    >
                        {pensioner.active ? (
                            <Power className="size-4" />
                        ) : (
                            <PowerOff className="size-4" />
                        )}
                    </Button>
                </IconActionTooltip>
            )}
            {canEnrollBiometrics &&
                pensioner.fingerprint_enrolled !== undefined && (
                    <IconActionTooltip label={fingerprintLabel}>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            aria-label={fingerprintLabel}
                            className={fingerprintClassName}
                            onClick={toggleFingerprint}
                        >
                            {pensioner.fingerprint_enrolled ? (
                                <Fingerprint className="size-4" />
                            ) : (
                                <ScanLine className="size-4" />
                            )}
                        </Button>
                    </IconActionTooltip>
                )}
        </div>
    );
}
