import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    BarChart3,
    CalendarRange,
    ClipboardCheck,
    LayoutGrid,
    SlidersHorizontal,
    Ticket,
    Users,
    Utensils,
    Wallet,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DiningPageHeader } from '@/components/dining/page-header';
import { StatCard } from '@/components/dining/stat-card';
import { CashStatusBadge } from '@/components/dining/status-badges';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCents, formatDate } from '@/lib/dining';
import { dashboard } from '@/routes';
import { index as attendancesIndex } from '@/routes/dining/attendances';
import { index as cashIndex } from '@/routes/dining/cash';
import { index as pensionersIndex } from '@/routes/dining/pensioners';
import { index as reportsIndex } from '@/routes/dining/reports';
import { edit as diningSettingsEdit } from '@/routes/dining/settings';

type DashboardProps = {
    from: string;
    to: string;
    consumptions: {
        breakfasts: number;
        lunches: number;
        rations: number;
        attendances: number;
    } | null;
    tickets: {
        tickets_count: number;
        ticket_amount_cents: number;
    } | null;
    pensioners: {
        registered: number;
        active: number;
        fingerprint_enrolled: number;
        credit_balance_cents: number;
        pending_debt_cents: number;
    } | null;
    cash: {
        status: 'open' | 'closed';
        expected_cash_cents: number | null;
        expected_tickets: number | null;
        opened_by_name: string | null;
    } | null;
};

export default function Dashboard({
    from,
    to,
    consumptions,
    tickets,
    pensioners,
    cash,
}: DashboardProps) {
    const { auth } = usePage().props;
    const dining = auth.dining;
    const [fromDate, setFromDate] = useState(from);
    const [toDate, setToDate] = useState(to);

    function applyFilter(event: FormEvent) {
        event.preventDefault();
        router.get(
            dashboard.url({ query: { from: fromDate, to: toDate } }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    }

    const hasAnyMetric = Boolean(consumptions || tickets || pensioners || cash);

    const quickLinks = [
        dining?.canViewAttendances && {
            title: 'Atenciones',
            subtitle: 'Registrar y consultar',
            href: attendancesIndex(),
            icon: ClipboardCheck,
        },
        dining?.canViewPensioners && {
            title: 'Pensionistas',
            subtitle: 'Padrón y fichas',
            href: pensionersIndex(),
            icon: Users,
        },
        dining?.canViewCash && {
            title: 'Caja',
            subtitle: 'Turnos y balances',
            href: cashIndex(),
            icon: Wallet,
        },
        dining?.canViewReports && {
            title: 'Reportes',
            subtitle: 'Métricas del periodo',
            href: reportsIndex(),
            icon: BarChart3,
        },
        dining?.canManageSettings && {
            title: 'Tarifas',
            subtitle: 'Precios del comedor',
            href: diningSettingsEdit(),
            icon: SlidersHorizontal,
        },
    ].filter((item): item is Exclude<typeof item, false | undefined> =>
        Boolean(item),
    );

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 px-4 pt-8 pb-12 sm:px-6">
            <Head title="Panel principal" />

            <DiningPageHeader
                icon={LayoutGrid}
                eyebrow="Comedor · Resumen operativo"
                title="Panel principal"
                description={`Periodo consultado: ${formatDate(from)}${from !== to ? ` al ${formatDate(to)}` : ''}.`}
                actions={
                    hasAnyMetric && (
                        <form
                            onSubmit={applyFilter}
                            className="flex flex-wrap items-end gap-2 rounded-xl border border-state-primary-border bg-card/90 p-3 shadow-xs"
                        >
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="dashboard-from"
                                    className="text-xs"
                                >
                                    Desde
                                </Label>
                                <Input
                                    id="dashboard-from"
                                    type="date"
                                    value={fromDate}
                                    onChange={(event) =>
                                        setFromDate(event.target.value)
                                    }
                                    className="h-9 w-36 bg-state-secondary/40"
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label
                                    htmlFor="dashboard-to"
                                    className="text-xs"
                                >
                                    Hasta
                                </Label>
                                <Input
                                    id="dashboard-to"
                                    type="date"
                                    value={toDate}
                                    onChange={(event) =>
                                        setToDate(event.target.value)
                                    }
                                    className="h-9 w-36 bg-state-secondary/40"
                                />
                            </div>
                            <Button type="submit" size="sm" className="h-9">
                                <CalendarRange className="size-4" />
                                Filtrar
                            </Button>
                        </form>
                    )
                }
            />

            {hasAnyMetric ? (
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {consumptions && (
                        <StatCard
                            label="Raciones servidas"
                            icon={Utensils}
                            value={consumptions.rations}
                            detail={`${consumptions.breakfasts} desayunos · ${consumptions.lunches} almuerzos · ${consumptions.attendances} atenciones`}
                        />
                    )}

                    {tickets && (
                        <StatCard
                            label="Tickets recibidos"
                            icon={Ticket}
                            value={tickets.tickets_count}
                            detail={`Valor acumulado: ${formatCents(tickets.ticket_amount_cents)}`}
                        />
                    )}

                    {pensioners && (
                        <StatCard
                            label="Pensionistas"
                            icon={Users}
                            value={
                                <>
                                    {pensioners.active}{' '}
                                    <span className="text-base font-normal text-muted-foreground">
                                        / {pensioners.registered}
                                    </span>
                                </>
                            }
                            detail={`${pensioners.fingerprint_enrolled} con huella · Saldo: ${formatCents(pensioners.credit_balance_cents)} · Deuda: ${formatCents(pensioners.pending_debt_cents)}`}
                        />
                    )}

                    {cash && (
                        <StatCard
                            label="Estado de Caja"
                            icon={Wallet}
                            detail={
                                cash.opened_by_name
                                    ? `Operador: ${cash.opened_by_name}`
                                    : undefined
                            }
                        >
                            <div className="mt-3">
                                <CashStatusBadge
                                    open={cash.status === 'open'}
                                />
                            </div>
                            <p className="mt-2 text-sm font-medium text-foreground">
                                {cash.status === 'open'
                                    ? `Esperado: ${formatCents(cash.expected_cash_cents)}`
                                    : 'Abre un turno para recibir tickets'}
                            </p>
                        </StatCard>
                    )}
                </div>
            ) : (
                <div className="rounded-2xl border border-dashed border-state-primary-border bg-card p-10 text-center">
                    <p className="text-base font-semibold text-foreground">
                        Bienvenido, {auth.user.name}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Tu cuenta aún no tiene permisos de operación del comedor
                        asignados.
                    </p>
                </div>
            )}

            {quickLinks.length > 0 && (
                <section className="space-y-3">
                    <h2 className="text-sm font-semibold tracking-wide text-muted-foreground uppercase">
                        Accesos rápidos
                    </h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        {quickLinks.map((item) => (
                            <Link
                                key={item.title}
                                href={item.href}
                                className="flex items-center gap-3 rounded-xl border border-state-secondary-border bg-card p-4 transition-colors hover:border-state-primary-border hover:bg-state-primary/50"
                            >
                                <item.icon className="size-5 shrink-0 text-primary" />
                                <div>
                                    <p className="text-sm font-semibold text-foreground">
                                        {item.title}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.subtitle}
                                    </p>
                                </div>
                            </Link>
                        ))}
                    </div>
                </section>
            )}
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Panel principal',
            href: dashboard(),
        },
    ],
};
