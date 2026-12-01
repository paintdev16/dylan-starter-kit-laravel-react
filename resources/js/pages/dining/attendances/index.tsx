import { Head, router, usePage } from '@inertiajs/react';
import { ClipboardCheck, Filter, RotateCcw } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { DiningPageHeader } from '@/components/dining/page-header';
import {
    CashStatusBadge,
    ConsumptionItemsList,
    type ConsumptionLine,
} from '@/components/dining/status-badges';
import DiningPagination, {
    type PaginatedResponse,
} from '@/components/dining-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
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
    SOURCE_LABELS,
} from '@/lib/dining';
import { cn } from '@/lib/utils';
import { index as attendancesIndex } from '@/routes/dining/attendances';

type FilterPensioner = {
    id: number;
    code: string;
    full_name: string;
    active: boolean;
};

type PensionerResults = {
    data: FilterPensioner[];
    has_more: boolean;
};

function PensionerHistoryFilter({
    url,
    selected,
    onSelect,
}: {
    url: string;
    selected: FilterPensioner | null;
    onSelect: (pensioner: FilterPensioner | null) => void;
}) {
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [attempt, setAttempt] = useState(0);
    const [response, setResponse] = useState<{
        key: string;
        results: PensionerResults | null;
    } | null>(null);
    const term = search.trim();
    const key = JSON.stringify([term, page, attempt]);
    const current = response?.key === key ? response : null;

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            const query = new URLSearchParams({ q: term, page: String(page) });
            try {
                const result = await fetch(`${url}?${query}`, {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                });
                if (!result.ok) {
                    throw new Error('Pensioner search failed');
                }
                const results: PensionerResults = await result.json();
                if (!controller.signal.aborted) {
                    setResponse({ key, results });
                }
            } catch {
                if (!controller.signal.aborted) {
                    setResponse({ key, results: null });
                }
            }
        }, 200);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [key, open, page, term, url]);

    function choose(pensioner: FilterPensioner | null) {
        onSelect(pensioner);
        setOpen(false);
    }

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);
                if (next) {
                    setSearch('');
                    setPage(1);
                    setResponse(null);
                }
            }}
        >
            <PopoverTrigger asChild>
                <Button
                    id="attendance-filter-pensioner"
                    type="button"
                    variant="outline"
                    className="min-w-0 justify-start bg-card font-normal"
                >
                    <span className="truncate">
                        {selected?.full_name ?? 'Todos los pensionistas'}
                    </span>
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                aria-label="Seleccionar pensionista"
                className="grid max-w-[calc(100vw-2rem)] gap-2 p-3"
            >
                <Input
                    aria-label="Buscar por nombre o código"
                    placeholder="Buscar por nombre o código"
                    value={search}
                    maxLength={120}
                    onChange={(event) => {
                        setSearch(event.target.value);
                        setPage(1);
                    }}
                />
                <Button
                    type="button"
                    variant="ghost"
                    className="justify-start"
                    onClick={() => choose(null)}
                >
                    Todos los pensionistas
                </Button>
                {!current && <p role="status">Buscando pensionistas…</p>}
                {current && !current.results && (
                    <div className="grid gap-2">
                        <p role="status">No se pudo cargar la búsqueda.</p>
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setAttempt((value) => value + 1)}
                        >
                            Reintentar
                        </Button>
                    </div>
                )}
                {current?.results && (
                    <>
                        {current.results.data.length === 0 && (
                            <p role="status">Sin coincidencias.</p>
                        )}
                        <div className="max-h-60 overflow-y-auto">
                            {current.results.data.map((pensioner) => (
                                <Button
                                    key={pensioner.id}
                                    type="button"
                                    variant="ghost"
                                    className="h-auto w-full justify-start px-2 text-left whitespace-normal"
                                    onClick={() => choose(pensioner)}
                                >
                                    <span>
                                        {pensioner.full_name} · {pensioner.code}
                                        {!pensioner.active && ' · Inactivo'}
                                    </span>
                                </Button>
                            ))}
                        </div>
                        {(page > 1 || current.results.has_more) && (
                            <div className="flex justify-between gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={page === 1}
                                    onClick={() => setPage(page - 1)}
                                >
                                    Anterior
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={!current.results.has_more}
                                    onClick={() => setPage(page + 1)}
                                >
                                    Siguiente
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </PopoverContent>
        </Popover>
    );
}

type AttendanceRow = {
    id: number;
    pensioner_id: number;
    pensioner_code: string;
    pensioner_name: string;
    operator_name: string;
    source: string;
    service_date: string;
    recorded_at: string;
    picked_up_by?: string | null;
    breakfasts?: number;
    lunches?: number;
    consumption_cents?: number;
    items?: ConsumptionLine[];
    tickets_count?: number;
    ticket_amount_cents?: number;
    movement_code?: string | null;
    balance_after_cents?: number;
};

type AttendanceFilters = {
    pensioner_id: string;
    source: string;
    from: string;
    to: string;
};

const EMPTY_FILTERS: AttendanceFilters = {
    pensioner_id: '',
    source: '',
    from: '',
    to: '',
};

export default function AttendancesIndex({
    attendances,
    selectedPensioner,
    historyPensionersUrl,
    context,
    filters,
}: {
    attendances: PaginatedResponse<AttendanceRow> | null;
    selectedPensioner: FilterPensioner | null;
    historyPensionersUrl: string | null;
    context: {
        ticket_value_cents: number;
        breakfast_price_cents: number;
        lunch_price_cents: number;
        cash_open: boolean;
    };
    filters: AttendanceFilters;
}) {
    const { auth } = usePage().props;
    const dining = auth.dining;
    const [historyFilters, setHistoryFilters] =
        useState<AttendanceFilters>(filters);
    const [chosenPensioner, setChosenPensioner] =
        useState<FilterPensioner | null>(selectedPensioner);

    const hasActiveFilters = Boolean(
        historyFilters.pensioner_id ||
        historyFilters.source ||
        historyFilters.from ||
        historyFilters.to ||
        filters.pensioner_id ||
        filters.source ||
        filters.from ||
        filters.to,
    );

    const visibleColumns =
        4 +
        (dining.canViewConsumptions ? 1 : 0) +
        (dining.canViewPayments ? 1 : 0);

    function visitWithFilters(next: AttendanceFilters) {
        const query: Record<string, string> = {};
        if (next.pensioner_id) {
            query.pensioner_id = next.pensioner_id;
        }
        if (next.source) {
            query.source = next.source;
        }
        if (next.from) {
            query.from = next.from;
        }
        if (next.to) {
            query.to = next.to;
        }
        router.get(
            attendancesIndex.url({ query }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    }

    function applyHistoryFilters(event: FormEvent) {
        event.preventDefault();
        visitWithFilters(historyFilters);
    }

    function resetHistoryFilters() {
        setHistoryFilters(EMPTY_FILTERS);
        visitWithFilters(EMPTY_FILTERS);
    }

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 px-4 pt-8 pb-12 sm:px-6">
            <Head title="Atenciones" />

            <DiningPageHeader
                icon={ClipboardCheck}
                eyebrow="Comedor · Atención diaria"
                title="Atenciones y consumos"
                description="Consulta y filtra el historial de consumos, entregas de tickets y registros diarios del comedor."
                badges={
                    <>
                        <CashStatusBadge open={context.cash_open} />
                        {attendances && (
                            <Badge
                                variant="outline"
                                className="border-info-border bg-info-surface text-info"
                            >
                                {attendances.meta.total}{' '}
                                {attendances.meta.total === 1
                                    ? 'registro'
                                    : 'registros'}
                            </Badge>
                        )}
                    </>
                }
                actions={
                    <div className="grid grid-cols-3 gap-2.5">
                        <div className="rounded-xl border border-state-primary-border bg-card/90 px-3.5 py-2.5">
                            <p className="text-[11px] text-muted-foreground">
                                Desayuno
                            </p>
                            <p className="mt-0.5 font-mono text-sm font-semibold text-foreground">
                                {formatCents(context.breakfast_price_cents)}
                            </p>
                        </div>
                        <div className="rounded-xl border border-state-primary-border bg-card/90 px-3.5 py-2.5">
                            <p className="text-[11px] text-muted-foreground">
                                Almuerzo
                            </p>
                            <p className="mt-0.5 font-mono text-sm font-semibold text-foreground">
                                {formatCents(context.lunch_price_cents)}
                            </p>
                        </div>
                        <div className="rounded-xl border border-state-primary-border bg-card/90 px-3.5 py-2.5">
                            <p className="text-[11px] text-muted-foreground">
                                Ticket
                            </p>
                            <p className="mt-0.5 font-mono text-sm font-semibold text-foreground">
                                {formatCents(context.ticket_value_cents)}
                            </p>
                        </div>
                    </div>
                }
            />

            {attendances ? (
                <section className="space-y-5 rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm sm:p-8">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="text-lg font-semibold text-foreground">
                                Historial de atenciones
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Filtra por pensionista, origen de identificación
                                o rango de fechas.
                            </p>
                        </div>
                        {hasActiveFilters && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={resetHistoryFilters}
                                className="text-muted-foreground hover:text-foreground"
                            >
                                <RotateCcw className="size-3.5" />
                                Limpiar filtros
                            </Button>
                        )}
                    </div>

                    <form
                        onSubmit={applyHistoryFilters}
                        className="grid items-end gap-3 rounded-xl border border-state-secondary-border bg-state-secondary/40 p-4 sm:grid-cols-2 lg:grid-cols-5"
                    >
                        <div className="grid gap-1.5">
                            <Label
                                htmlFor="attendance-filter-pensioner"
                                className="text-xs text-muted-foreground"
                            >
                                Pensionista
                            </Label>
                            {historyPensionersUrl && (
                                <PensionerHistoryFilter
                                    url={historyPensionersUrl}
                                    selected={
                                        historyFilters.pensioner_id
                                            ? chosenPensioner
                                            : null
                                    }
                                    onSelect={(pensioner) => {
                                        setChosenPensioner(pensioner);
                                        setHistoryFilters((current) => ({
                                            ...current,
                                            pensioner_id: pensioner
                                                ? String(pensioner.id)
                                                : '',
                                        }));
                                    }}
                                />
                            )}
                        </div>

                        <div className="grid gap-1.5">
                            <Label
                                htmlFor="attendance-filter-source"
                                className="text-xs text-muted-foreground"
                            >
                                Origen
                            </Label>
                            <Select
                                value={historyFilters.source || 'all'}
                                onValueChange={(value) =>
                                    setHistoryFilters((current) => ({
                                        ...current,
                                        source: value === 'all' ? '' : value,
                                    }))
                                }
                            >
                                <SelectTrigger
                                    id="attendance-filter-source"
                                    className="bg-card"
                                >
                                    <SelectValue placeholder="Todos los orígenes" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los orígenes
                                    </SelectItem>
                                    <SelectItem value="global_search">
                                        Búsqueda global
                                    </SelectItem>
                                    <SelectItem value="manual_search">
                                        Búsqueda manual
                                    </SelectItem>
                                    <SelectItem value="biometric_match">
                                        Huella biométrica
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="grid gap-1.5">
                            <Label
                                htmlFor="attendance-filter-from"
                                className="text-xs text-muted-foreground"
                            >
                                Desde
                            </Label>
                            <Input
                                id="attendance-filter-from"
                                type="date"
                                value={historyFilters.from}
                                onChange={(event) =>
                                    setHistoryFilters((current) => ({
                                        ...current,
                                        from: event.target.value,
                                    }))
                                }
                                className="bg-card"
                            />
                        </div>

                        <div className="grid gap-1.5">
                            <Label
                                htmlFor="attendance-filter-to"
                                className="text-xs text-muted-foreground"
                            >
                                Hasta
                            </Label>
                            <Input
                                id="attendance-filter-to"
                                type="date"
                                value={historyFilters.to}
                                onChange={(event) =>
                                    setHistoryFilters((current) => ({
                                        ...current,
                                        to: event.target.value,
                                    }))
                                }
                                className="bg-card"
                            />
                        </div>

                        <Button
                            type="submit"
                            variant="outline"
                            className="bg-card"
                        >
                            <Filter className="size-4" />
                            Filtrar
                        </Button>
                    </form>

                    <div className="overflow-hidden rounded-xl border border-state-secondary-border">
                        <Table>
                            <TableHeader className="bg-state-secondary">
                                <TableRow>
                                    <TableHead>Fecha</TableHead>
                                    <TableHead>Pensionista</TableHead>
                                    <TableHead>Origen</TableHead>
                                    {dining.canViewConsumptions && (
                                        <TableHead>Consumo</TableHead>
                                    )}
                                    {dining.canViewPayments && (
                                        <TableHead>Tickets</TableHead>
                                    )}
                                    <TableHead>Operador</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {attendances.data.length === 0 ? (
                                    <TableRow>
                                        <TableCell
                                            colSpan={visibleColumns}
                                            className="h-24 text-center text-muted-foreground"
                                        >
                                            Sin atenciones para los filtros
                                            seleccionados.
                                        </TableCell>
                                    </TableRow>
                                ) : (
                                    attendances.data.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="text-xs">
                                                <div className="font-medium">
                                                    {formatDate(
                                                        row.service_date,
                                                    )}
                                                </div>
                                                <div className="text-muted-foreground">
                                                    {formatDateTime(
                                                        row.recorded_at,
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-sm">
                                                <span className="font-medium">
                                                    {row.pensioner_name}
                                                </span>
                                                {row.picked_up_by && (
                                                    <div className="text-xs text-muted-foreground">
                                                        Recoge:{' '}
                                                        {row.picked_up_by}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        row.source ===
                                                            'biometric_match' &&
                                                            'border-info-border bg-info-surface text-info',
                                                    )}
                                                >
                                                    {SOURCE_LABELS[
                                                        row.source
                                                    ] ?? row.source}
                                                </Badge>
                                            </TableCell>
                                            {dining.canViewConsumptions && (
                                                <TableCell className="text-xs">
                                                    {row.items &&
                                                    row.items.length > 0 ? (
                                                        <>
                                                            <ConsumptionItemsList
                                                                items={
                                                                    row.items
                                                                }
                                                            />
                                                            <div className="font-mono font-semibold">
                                                                {formatCents(
                                                                    row.consumption_cents,
                                                                )}
                                                            </div>
                                                        </>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </TableCell>
                                            )}
                                            {dining.canViewPayments && (
                                                <TableCell className="text-xs">
                                                    {(row.tickets_count ?? 0) >
                                                    0 ? (
                                                        <div>
                                                            <div className="font-mono font-semibold text-success">
                                                                {
                                                                    row.tickets_count
                                                                }{' '}
                                                                ·{' '}
                                                                {formatCents(
                                                                    row.ticket_amount_cents,
                                                                )}
                                                            </div>
                                                            {row.movement_code && (
                                                                <div className="font-mono text-[11px] text-muted-foreground">
                                                                    {
                                                                        row.movement_code
                                                                    }
                                                                </div>
                                                            )}
                                                        </div>
                                                    ) : (
                                                        '—'
                                                    )}
                                                </TableCell>
                                            )}
                                            <TableCell className="text-xs text-muted-foreground">
                                                {row.operator_name}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </div>

                    <DiningPagination
                        meta={attendances.meta}
                        links={attendances.links}
                    />
                </section>
            ) : (
                <section className="rounded-2xl border border-dashed border-state-primary-border bg-card p-10 text-center">
                    <p className="text-sm font-semibold text-foreground">
                        Usa el buscador superior (Ctrl + K) para registrar una
                        atención
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Busca un pensionista activo por nombre o DNI para abrir
                        el panel de registro.
                    </p>
                </section>
            )}
        </div>
    );
}

AttendancesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Atenciones',
            href: attendancesIndex(),
        },
    ],
};
