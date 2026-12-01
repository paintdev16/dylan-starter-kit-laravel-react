import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Ticket, UserRound, Utensils } from 'lucide-react';
import { useState } from 'react';
import { DiningPageHeader } from '@/components/dining/page-header';
import { PensionerActionButtons } from '@/components/dining/pensioner-actions';
import {
    PensionerFormDialog,
    type LinkableUserOption,
} from '@/components/dining/pensioner-form-dialog';
import {
    BalanceAmount,
    ConsumptionItemsList,
    FingerprintStatusBadge,
    PensionerStatusBadge,
    type ConsumptionLine,
} from '@/components/dining/status-badges';
import DiningPagination, {
    type PaginatedResponse,
} from '@/components/dining-pagination';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    formatCents,
    formatDate,
    formatDateTime,
    MOVEMENT_TYPE_LABELS,
} from '@/lib/dining';
import type { PensionerItem } from '@/pages/dining/pensioners/index';
import { index as pensionersIndex } from '@/routes/dining/pensioners';

type ConsumptionEntry = {
    id: number;
    service_date: string;
    recorded_at: string;
    operator_name: string;
    picked_up_by: string | null;
    breakfasts: number;
    lunches: number;
    consumption_cents: number;
    items: ConsumptionLine[];
};

type PaymentEntry = {
    id: number;
    code: string;
    type: string;
    operator_name: string;
    description: string;
    amount_cents: number;
    ticket_count: number | null;
    service_date: string;
    recorded_at: string;
};

type MonthlyConsumption = {
    month: string;
    entries: number;
    breakfasts: number;
    lunches: number;
    consumption_cents: number;
};

type MonthlyPayment = {
    month: string;
    entries: number;
    tickets_count: number;
    amount_cents: number;
};

export default function PensionerShow({
    pensioner,
    monthly,
    consumptions,
    payments,
    users = [],
}: {
    pensioner: PensionerItem & { fingerprint_enrolled: boolean };
    monthly: {
        consumptions: MonthlyConsumption[];
        payments: MonthlyPayment[];
    };
    consumptions: PaginatedResponse<ConsumptionEntry> | null;
    payments: PaginatedResponse<PaymentEntry> | null;
    users?: LinkableUserOption[];
}) {
    const { auth } = usePage().props;
    const dining = auth.dining;
    const [editOpen, setEditOpen] = useState(false);

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 px-4 pt-8 pb-12 sm:px-6">
            <Head title={`Ficha - ${pensioner.full_name}`} />

            <div className="flex flex-wrap items-center justify-between gap-3">
                <Button variant="outline" size="sm" asChild>
                    <Link href={pensionersIndex()}>
                        <ArrowLeft className="size-4" />
                        Volver al padrón
                    </Link>
                </Button>
                <PensionerActionButtons
                    pensioner={pensioner}
                    canUpdate={dining.canUpdatePensioners}
                    canEnrollBiometrics={dining.canEnrollBiometrics}
                    onEdit={() => setEditOpen(true)}
                    variant="labeled"
                />
            </div>

            <DiningPageHeader
                icon={UserRound}
                title={pensioner.full_name}
                description={`DNI: ${pensioner.dni ?? 'No registrado'} · Teléfono: ${pensioner.phone ?? 'No registrado'}`}
                badges={
                    <>
                        <PensionerStatusBadge active={pensioner.active} />
                        <FingerprintStatusBadge
                            enrolled={pensioner.fingerprint_enrolled}
                            verbose
                        />
                    </>
                }
                actions={
                    <div className="grid grid-cols-2 gap-3">
                        <div className="rounded-xl border border-state-primary-border bg-card/90 px-4 py-3">
                            <p className="text-xs text-muted-foreground">
                                Saldo actual
                            </p>
                            <p className="mt-1 text-xl">
                                <BalanceAmount
                                    cents={pensioner.balance_cents}
                                />
                            </p>
                        </div>
                        <div className="rounded-xl border border-state-primary-border bg-card/90 px-4 py-3">
                            <p className="text-xs text-muted-foreground">
                                Tickets acumulados
                            </p>
                            <p className="mt-1 font-mono text-xl font-semibold text-foreground">
                                {pensioner.tickets_balance}
                            </p>
                        </div>
                    </div>
                }
            />

            {consumptions && (
                <section className="space-y-4 rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm">
                    <div className="flex items-center gap-2">
                        <Utensils className="size-5 text-primary" />
                        <h2 className="text-lg font-semibold text-foreground">
                            Historial de consumos
                        </h2>
                    </div>

                    {monthly.consumptions.length > 0 && (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {monthly.consumptions.map((row) => (
                                <div
                                    key={row.month}
                                    className="rounded-xl border border-state-secondary-border bg-state-secondary/40 p-3.5 text-xs"
                                >
                                    <p className="font-semibold text-foreground">
                                        {row.month}
                                    </p>
                                    <p className="mt-1 text-muted-foreground">
                                        {row.breakfasts} desayunos ·{' '}
                                        {row.lunches} almuerzos
                                    </p>
                                    <p className="mt-1 font-mono font-semibold text-foreground">
                                        {formatCents(row.consumption_cents)}
                                    </p>
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="overflow-hidden rounded-xl border border-state-secondary-border">
                        <Table>
                            <TableHeader className="bg-state-secondary">
                                <TableRow>
                                    <TableHead>Fecha</TableHead>
                                    <TableHead>Detalle</TableHead>
                                    <TableHead>Recogido por</TableHead>
                                    <TableHead>Operador</TableHead>
                                    <TableHead className="text-right">
                                        Total
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {consumptions.data.length === 0 ? (
                                    <TableRow>
                                        <TableCell
                                            colSpan={5}
                                            className="h-24 text-center text-muted-foreground"
                                        >
                                            Sin consumos registrados.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    consumptions.data.map((entry) => (
                                        <TableRow key={entry.id}>
                                            <TableCell className="text-xs">
                                                <div className="font-medium">
                                                    {formatDate(
                                                        entry.service_date,
                                                    )}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {formatDateTime(
                                                        entry.recorded_at,
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <ConsumptionItemsList
                                                    items={entry.items}
                                                    showSubtotal
                                                />
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {entry.picked_up_by ??
                                                    'Titular'}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {entry.operator_name}
                                            </TableCell>
                                            <TableCell className="text-right font-mono font-semibold">
                                                {formatCents(
                                                    entry.consumption_cents,
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </div>
                    <DiningPagination
                        meta={consumptions.meta}
                        links={consumptions.links}
                    />
                </section>
            )}

            {payments && (
                <section className="space-y-4 rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm">
                    <div className="flex items-center gap-2">
                        <Ticket className="size-5 text-primary" />
                        <h2 className="text-lg font-semibold text-foreground">
                            Historial de abonos y tickets
                        </h2>
                    </div>

                    {monthly.payments.length > 0 && (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {monthly.payments.map((row) => (
                                <div
                                    key={row.month}
                                    className="rounded-xl border border-state-secondary-border bg-state-secondary/40 p-3.5 text-xs"
                                >
                                    <p className="font-semibold text-foreground">
                                        {row.month}
                                    </p>
                                    <p className="mt-1 text-muted-foreground">
                                        {row.tickets_count} tickets ·{' '}
                                        {row.entries} abonos
                                    </p>
                                    <p className="mt-1 font-mono font-semibold text-success">
                                        {formatCents(row.amount_cents)}
                                    </p>
                                </div>
                            ))}
                        </div>
                    )}

                    <div className="overflow-hidden rounded-xl border border-state-secondary-border">
                        <Table>
                            <TableHeader className="bg-state-secondary">
                                <TableRow>
                                    <TableHead>Código</TableHead>
                                    <TableHead>Fecha</TableHead>
                                    <TableHead>Tipo</TableHead>
                                    <TableHead>Tickets</TableHead>
                                    <TableHead>Operador</TableHead>
                                    <TableHead className="text-right">
                                        Monto
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {payments.data.length === 0 ? (
                                    <TableRow>
                                        <TableCell
                                            colSpan={6}
                                            className="h-24 text-center text-muted-foreground"
                                        >
                                            Sin abonos registrados.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    payments.data.map((entry) => (
                                        <TableRow key={entry.id}>
                                            <TableCell className="font-mono text-xs font-semibold text-primary">
                                                {entry.code}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {formatDate(entry.service_date)}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {MOVEMENT_TYPE_LABELS[
                                                    entry.type
                                                ] ?? entry.type}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {entry.ticket_count ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {entry.operator_name}
                                            </TableCell>
                                            <TableCell className="text-right font-mono font-semibold text-success">
                                                {formatCents(
                                                    entry.amount_cents,
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </div>
                    <DiningPagination
                        meta={payments.meta}
                        links={payments.links}
                    />
                </section>
            )}

            <PensionerFormDialog
                open={editOpen}
                onOpenChange={setEditOpen}
                pensioner={pensioner}
                users={users}
            />
        </div>
    );
}

PensionerShow.layout = {
    breadcrumbs: [
        {
            title: 'Pensionistas',
            href: pensionersIndex(),
        },
        {
            title: 'Ficha',
            href: '#',
        },
    ],
};
