import { Head, router } from '@inertiajs/react';
import { es } from 'date-fns/locale';
import { BarChart3, CalendarIcon, CalendarRange, Clock } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Bar, BarChart, CartesianGrid, Cell, XAxis, YAxis } from 'recharts';
import { DiningPageHeader } from '@/components/dining/page-header';
import { StatCard } from '@/components/dining/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
    type ChartConfig,
} from '@/components/ui/chart';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { formatCents, formatDate } from '@/lib/dining';
import { cn } from '@/lib/utils';
import { index as reportsIndex } from '@/routes/dining/reports';

type ReportTotals = {
    breakfasts: number;
    lunches: number;
    economic_lunches: number;
    special_lunches: number;
    attendances: number;
    third_party_pickups: number;
    tickets_count: number;
    ticket_amount_cents: number;
    consumption_cents: number;
};

type DailyRow = ReportTotals & {
    date: string;
};

const PORTIONS_COLORS = {
    economic_lunches: '#fb923c',
    special_lunches: '#8b5cf6',
    breakfasts: '#f59e0b',
} as const;

const ACTIVITY_COLORS = {
    attendances: '#a78bfa',
    third_party_pickups: '#2dd4bf',
    tickets_count: '#60a5fa',
} as const;

const portionsChartConfig = {
    economic_lunches: {
        label: 'Almuerzos económicos',
        color: PORTIONS_COLORS.economic_lunches,
    },
    special_lunches: {
        label: 'Almuerzos especiales',
        color: PORTIONS_COLORS.special_lunches,
    },
    breakfasts: {
        label: 'Desayunos',
        color: PORTIONS_COLORS.breakfasts,
    },
} satisfies ChartConfig;

const activityChartConfig = {
    attendances: {
        label: 'Atenciones registradas',
        color: ACTIVITY_COLORS.attendances,
    },
    third_party_pickups: {
        label: 'Retiros por terceros',
        color: ACTIVITY_COLORS.third_party_pickups,
    },
    tickets_count: {
        label: 'Tickets recibidos',
        color: ACTIVITY_COLORS.tickets_count,
    },
} satisfies ChartConfig;

function formatShortDay(dateString: string): string {
    const parts = dateString.split('-');
    if (parts.length !== 3) {
        return dateString;
    }
    return `${parts[2]}/${parts[1]}`;
}

function toIsoDate(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function parseIsoDate(value: string): Date | undefined {
    const parts = value.split('-').map(Number);
    if (parts.length !== 3 || parts.some((n) => Number.isNaN(n))) {
        return undefined;
    }
    return new Date(parts[0], parts[1] - 1, parts[2]);
}

function DatePickerField({
    id,
    label,
    value,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (nextIso: string) => void;
}) {
    const [open, setOpen] = useState(false);
    const selectedDate = parseIsoDate(value);

    return (
        <div className="grid gap-1">
            <Label htmlFor={id} className="text-xs">
                {label}
            </Label>
            <Popover open={open} onOpenChange={setOpen}>
                <PopoverTrigger asChild>
                    <Button
                        id={id}
                        type="button"
                        variant="outline"
                        size="sm"
                        className={cn(
                            'h-9 w-36 justify-start bg-state-secondary/40 px-2.5 text-left font-mono text-xs font-normal',
                            !selectedDate && 'text-muted-foreground',
                        )}
                    >
                        <CalendarIcon className="size-3.5 shrink-0 text-muted-foreground" />
                        <span>{value ? formatDate(value) : 'Seleccionar'}</span>
                    </Button>
                </PopoverTrigger>
                <PopoverContent className="w-auto p-0" align="start">
                    <Calendar
                        mode="single"
                        locale={es}
                        selected={selectedDate}
                        defaultMonth={selectedDate}
                        onSelect={(date) => {
                            if (!date) {
                                return;
                            }
                            onChange(toIsoDate(date));
                            setOpen(false);
                        }}
                    />
                </PopoverContent>
            </Popover>
        </div>
    );
}

function ChartLegendPill({
    color,
    label,
    value,
}: {
    color: string;
    label: string;
    value: number;
}) {
    return (
        <span className="inline-flex items-center gap-1.5 rounded-full border border-state-secondary-border bg-state-secondary/60 px-2.5 py-1 text-xs">
            <span
                className="size-2 shrink-0 rounded-full"
                style={{ backgroundColor: color }}
                aria-hidden="true"
            />
            <span className="text-muted-foreground">{label}</span>
            <span className="font-mono font-semibold text-foreground tabular-nums">
                {value}
            </span>
        </span>
    );
}

export default function ReportsIndex({
    from,
    to,
    businessToday,
    lastSevenDaysFrom,
    totals,
    daily,
}: {
    from: string;
    to: string;
    businessToday: string;
    lastSevenDaysFrom: string;
    totals: ReportTotals;
    daily: DailyRow[];
}) {
    const [fromDate, setFromDate] = useState(from);
    const [toDate, setToDate] = useState(to);

    const today = businessToday;
    const sevenDaysAgo = lastSevenDaysFrom;
    const isSingleDay = from === to;
    const isToday = isSingleDay && from === today;
    const isLast7Days = from === sevenDaysAgo && to === today;

    const periodLabel = isToday
        ? 'Periodo: Hoy'
        : isLast7Days
          ? 'Periodo: Últimos 7 días'
          : isSingleDay
            ? `Periodo: ${formatDate(from)}`
            : `Periodo: ${daily.length} días`;

    const rangeLabel = isSingleDay
        ? formatDate(from)
        : `${formatDate(from)} – ${formatDate(to)}`;

    function queryPeriod(nextFrom: string, nextTo: string) {
        setFromDate(nextFrom);
        setToDate(nextTo);
        router.get(
            reportsIndex.url({ query: { from: nextFrom, to: nextTo } }),
            {},
            { preserveState: true },
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        queryPeriod(fromDate, toDate);
    }

    const singleDayPortionsData = [
        {
            key: 'economic_lunches',
            label: 'Económicos',
            fullLabel: 'Almuerzos económicos',
            value: totals.economic_lunches,
            fill: PORTIONS_COLORS.economic_lunches,
        },
        {
            key: 'special_lunches',
            label: 'Especiales',
            fullLabel: 'Almuerzos especiales',
            value: totals.special_lunches,
            fill: PORTIONS_COLORS.special_lunches,
        },
        {
            key: 'breakfasts',
            label: 'Desayunos',
            fullLabel: 'Desayunos',
            value: totals.breakfasts,
            fill: PORTIONS_COLORS.breakfasts,
        },
    ];

    const singleDayActivityData = [
        {
            key: 'attendances',
            label: 'Atenciones',
            fullLabel: 'Atenciones registradas',
            value: totals.attendances,
            fill: ACTIVITY_COLORS.attendances,
        },
        {
            key: 'third_party_pickups',
            label: 'Retiros',
            fullLabel: 'Retiros por terceros',
            value: totals.third_party_pickups,
            fill: ACTIVITY_COLORS.third_party_pickups,
        },
        {
            key: 'tickets_count',
            label: 'Tickets',
            fullLabel: 'Tickets recibidos',
            value: totals.tickets_count,
            fill: ACTIVITY_COLORS.tickets_count,
        },
    ];

    const multiDayChartData = daily.map((row) => ({
        ...row,
        shortDate: formatShortDay(row.date),
        formattedDate: formatDate(row.date),
    }));

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 px-4 pt-8 pb-12 sm:px-6">
            <Head title="Reportes del comedor" />

            <DiningPageHeader
                icon={BarChart3}
                eyebrow="Comedor · Métricas"
                title="Reportes"
                description={`Resumen operativo del ${rangeLabel} (${daily.length} ${daily.length === 1 ? 'día' : 'días'}).`}
                badges={
                    <Badge
                        variant="outline"
                        className="gap-1.5 border-info-border bg-info-surface text-info"
                    >
                        <Clock className="size-3" aria-hidden="true" />
                        {periodLabel}
                    </Badge>
                }
                actions={
                    <form
                        onSubmit={submit}
                        className="flex flex-wrap items-end gap-2 rounded-xl border border-state-primary-border bg-card/90 p-3 shadow-xs"
                    >
                        <DatePickerField
                            id="report-from"
                            label="Desde"
                            value={fromDate}
                            onChange={(nextFrom) => {
                                setFromDate(nextFrom);
                                if (toDate && nextFrom > toDate) {
                                    setToDate(nextFrom);
                                }
                            }}
                        />
                        <DatePickerField
                            id="report-to"
                            label="Hasta"
                            value={toDate}
                            onChange={(nextTo) => {
                                setToDate(nextTo);
                                if (fromDate && nextTo < fromDate) {
                                    setFromDate(nextTo);
                                }
                            }}
                        />
                        <Button
                            type="button"
                            variant={isToday ? 'secondary' : 'outline'}
                            size="sm"
                            className="h-9"
                            onClick={() => queryPeriod(today, today)}
                        >
                            Hoy
                        </Button>
                        <Button
                            type="button"
                            variant={isLast7Days ? 'secondary' : 'outline'}
                            size="sm"
                            className="h-9"
                            onClick={() => queryPeriod(sevenDaysAgo, today)}
                        >
                            Últimos 7 días
                        </Button>
                        <Button type="submit" size="sm" className="h-9">
                            <CalendarRange className="size-4" />
                            Consultar
                        </Button>
                    </form>
                }
            />

            <section className="space-y-4">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 className="text-lg font-semibold text-foreground">
                        Actividad por día
                    </h2>
                    <span className="font-mono text-xs text-muted-foreground">
                        {rangeLabel}
                    </span>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="space-y-4 rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm">
                        <div className="space-y-3">
                            <h3 className="text-base font-semibold text-foreground">
                                Raciones servidas
                            </h3>
                            <div className="flex flex-wrap gap-2">
                                <ChartLegendPill
                                    color={PORTIONS_COLORS.economic_lunches}
                                    label="Almuerzos económicos"
                                    value={totals.economic_lunches}
                                />
                                <ChartLegendPill
                                    color={PORTIONS_COLORS.special_lunches}
                                    label="Almuerzos especiales"
                                    value={totals.special_lunches}
                                />
                                <ChartLegendPill
                                    color={PORTIONS_COLORS.breakfasts}
                                    label="Desayunos"
                                    value={totals.breakfasts}
                                />
                            </div>
                        </div>

                        <ChartContainer
                            config={portionsChartConfig}
                            className="h-64 w-full"
                        >
                            {isSingleDay ? (
                                <BarChart
                                    data={singleDayPortionsData}
                                    margin={{
                                        top: 12,
                                        right: 12,
                                        left: -16,
                                        bottom: 0,
                                    }}
                                >
                                    <CartesianGrid
                                        vertical={false}
                                        strokeDasharray="3 3"
                                        className="stroke-border/60"
                                    />
                                    <XAxis
                                        dataKey="label"
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                    />
                                    <YAxis
                                        allowDecimals={false}
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                    />
                                    <ChartTooltip
                                        cursor={{
                                            fill: 'var(--muted)',
                                            opacity: 0.35,
                                        }}
                                        content={
                                            <ChartTooltipContent
                                                hideLabel
                                                formatter={(
                                                    value,
                                                    _name,
                                                    item,
                                                ) => (
                                                    <div className="flex w-full items-center justify-between gap-4">
                                                        <span className="flex items-center gap-2 text-muted-foreground">
                                                            <span
                                                                className="size-2.5 rounded-full"
                                                                style={{
                                                                    backgroundColor:
                                                                        typeof item
                                                                            .payload
                                                                            ?.fill ===
                                                                        'string'
                                                                            ? item
                                                                                  .payload
                                                                                  .fill
                                                                            : '',
                                                                }}
                                                            />
                                                            {typeof item.payload
                                                                ?.fullLabel ===
                                                            'string'
                                                                ? item.payload
                                                                      .fullLabel
                                                                : ''}
                                                        </span>
                                                        <span className="font-mono font-semibold text-foreground tabular-nums">
                                                            {value}
                                                        </span>
                                                    </div>
                                                )}
                                            />
                                        }
                                    />
                                    <Bar
                                        dataKey="value"
                                        radius={[6, 6, 0, 0]}
                                        maxBarSize={44}
                                    >
                                        {singleDayPortionsData.map((entry) => (
                                            <Cell
                                                key={entry.key}
                                                fill={entry.fill}
                                            />
                                        ))}
                                    </Bar>
                                </BarChart>
                            ) : (
                                <BarChart
                                    data={multiDayChartData}
                                    margin={{
                                        top: 12,
                                        right: 12,
                                        left: -16,
                                        bottom: 0,
                                    }}
                                >
                                    <CartesianGrid
                                        vertical={false}
                                        strokeDasharray="3 3"
                                        className="stroke-border/60"
                                    />
                                    <XAxis
                                        dataKey="shortDate"
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                    />
                                    <YAxis
                                        allowDecimals={false}
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                    />
                                    <ChartTooltip
                                        cursor={{
                                            fill: 'var(--muted)',
                                            opacity: 0.35,
                                        }}
                                        content={
                                            <ChartTooltipContent
                                                labelFormatter={(
                                                    _label,
                                                    items,
                                                ) =>
                                                    typeof items[0]?.payload
                                                        ?.formattedDate ===
                                                    'string'
                                                        ? items[0].payload
                                                              .formattedDate
                                                        : ''
                                                }
                                            />
                                        }
                                    />
                                    <Bar
                                        dataKey="economic_lunches"
                                        fill="var(--color-economic_lunches)"
                                        radius={[4, 4, 0, 0]}
                                        maxBarSize={24}
                                    />
                                    <Bar
                                        dataKey="special_lunches"
                                        fill="var(--color-special_lunches)"
                                        radius={[4, 4, 0, 0]}
                                        maxBarSize={24}
                                    />
                                    <Bar
                                        dataKey="breakfasts"
                                        fill="var(--color-breakfasts)"
                                        radius={[4, 4, 0, 0]}
                                        maxBarSize={24}
                                    />
                                </BarChart>
                            )}
                        </ChartContainer>
                    </div>

                    <div className="space-y-4 rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm">
                        <div className="space-y-3">
                            <h3 className="text-base font-semibold text-foreground">
                                Atenciones y tickets
                            </h3>
                            <div className="flex flex-wrap gap-2">
                                <ChartLegendPill
                                    color={ACTIVITY_COLORS.attendances}
                                    label="Atenciones registradas"
                                    value={totals.attendances}
                                />
                                <ChartLegendPill
                                    color={ACTIVITY_COLORS.third_party_pickups}
                                    label="Retiros por terceros"
                                    value={totals.third_party_pickups}
                                />
                                <ChartLegendPill
                                    color={ACTIVITY_COLORS.tickets_count}
                                    label="Tickets recibidos"
                                    value={totals.tickets_count}
                                />
                            </div>
                        </div>

                        <ChartContainer
                            config={activityChartConfig}
                            className="h-64 w-full"
                        >
                            {isSingleDay ? (
                                <BarChart
                                    data={singleDayActivityData}
                                    margin={{
                                        top: 12,
                                        right: 12,
                                        left: -16,
                                        bottom: 0,
                                    }}
                                >
                                    <CartesianGrid
                                        vertical={false}
                                        strokeDasharray="3 3"
                                        className="stroke-border/60"
                                    />
                                    <XAxis
                                        dataKey="label"
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                    />
                                    <YAxis
                                        allowDecimals={false}
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                    />
                                    <ChartTooltip
                                        cursor={{
                                            fill: 'var(--muted)',
                                            opacity: 0.35,
                                        }}
                                        content={
                                            <ChartTooltipContent
                                                hideLabel
                                                formatter={(
                                                    value,
                                                    _name,
                                                    item,
                                                ) => (
                                                    <div className="flex w-full items-center justify-between gap-4">
                                                        <span className="flex items-center gap-2 text-muted-foreground">
                                                            <span
                                                                className="size-2.5 rounded-full"
                                                                style={{
                                                                    backgroundColor:
                                                                        typeof item
                                                                            .payload
                                                                            ?.fill ===
                                                                        'string'
                                                                            ? item
                                                                                  .payload
                                                                                  .fill
                                                                            : '',
                                                                }}
                                                            />
                                                            {typeof item.payload
                                                                ?.fullLabel ===
                                                            'string'
                                                                ? item.payload
                                                                      .fullLabel
                                                                : ''}
                                                        </span>
                                                        <span className="font-mono font-semibold text-foreground tabular-nums">
                                                            {value}
                                                        </span>
                                                    </div>
                                                )}
                                            />
                                        }
                                    />
                                    <Bar
                                        dataKey="value"
                                        radius={[6, 6, 0, 0]}
                                        maxBarSize={44}
                                    >
                                        {singleDayActivityData.map((entry) => (
                                            <Cell
                                                key={entry.key}
                                                fill={entry.fill}
                                            />
                                        ))}
                                    </Bar>
                                </BarChart>
                            ) : (
                                <BarChart
                                    data={multiDayChartData}
                                    margin={{
                                        top: 12,
                                        right: 12,
                                        left: -16,
                                        bottom: 0,
                                    }}
                                >
                                    <CartesianGrid
                                        vertical={false}
                                        strokeDasharray="3 3"
                                        className="stroke-border/60"
                                    />
                                    <XAxis
                                        dataKey="shortDate"
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                    />
                                    <YAxis
                                        allowDecimals={false}
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                    />
                                    <ChartTooltip
                                        cursor={{
                                            fill: 'var(--muted)',
                                            opacity: 0.35,
                                        }}
                                        content={
                                            <ChartTooltipContent
                                                labelFormatter={(
                                                    _label,
                                                    items,
                                                ) =>
                                                    typeof items[0]?.payload
                                                        ?.formattedDate ===
                                                    'string'
                                                        ? items[0].payload
                                                              .formattedDate
                                                        : ''
                                                }
                                            />
                                        }
                                    />
                                    <Bar
                                        dataKey="attendances"
                                        fill="var(--color-attendances)"
                                        radius={[4, 4, 0, 0]}
                                        maxBarSize={24}
                                    />
                                    <Bar
                                        dataKey="third_party_pickups"
                                        fill="var(--color-third_party_pickups)"
                                        radius={[4, 4, 0, 0]}
                                        maxBarSize={24}
                                    />
                                    <Bar
                                        dataKey="tickets_count"
                                        fill="var(--color-tickets_count)"
                                        radius={[4, 4, 0, 0]}
                                        maxBarSize={24}
                                    />
                                </BarChart>
                            )}
                        </ChartContainer>
                    </div>
                </div>
            </section>

            <section className="grid gap-4 sm:grid-cols-2">
                <StatCard
                    label="Consumo valorizado"
                    value={formatCents(totals.consumption_cents)}
                    valueClassName="font-mono text-2xl"
                    detail={`${totals.breakfasts + totals.lunches} raciones totales en el periodo`}
                />
                <StatCard
                    label="Tickets abonados"
                    value={formatCents(totals.ticket_amount_cents)}
                    valueClassName="font-mono text-2xl text-success"
                    detail={`${totals.tickets_count} tickets físicos recibidos`}
                />
            </section>
        </div>
    );
}

ReportsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Reportes',
            href: reportsIndex(),
        },
    ],
};
