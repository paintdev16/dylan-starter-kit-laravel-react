import { Head, router, usePage } from '@inertiajs/react';
import {
    Calculator,
    DoorClosed,
    DoorOpen,
    Search,
    Ticket,
    Wallet,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import {
    audit as auditCash,
    close as closeCash,
    open as openCash,
    ticketValue as updateTicketValue,
} from '@/actions/App/Http/Controllers/Web/Dining/CashController';
import { DiningPageHeader } from '@/components/dining/page-header';
import { StatCard } from '@/components/dining/stat-card';
import { CashStatusBadge } from '@/components/dining/status-badges';
import DiningPagination, {
    type PaginatedResponse,
} from '@/components/dining-pagination';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    centsToInput,
    formatCents,
    formatDate,
    formatDateTime,
    MOVEMENT_TYPE_LABELS,
    solesToCents,
} from '@/lib/dining';
import { cn } from '@/lib/utils';
import { index as cashIndex } from '@/routes/dining/cash';

type CashAuditItem = {
    id: number;
    operator_name: string;
    audited_at: string;
    is_final: boolean;
    expected_tickets: number;
    counted_tickets: number;
    ticket_diff: number;
    expected_cash_cents: number;
    counted_cash_cents: number;
    cash_diff_cents: number;
};

type CashSessionItem = {
    id: number;
    status: string;
    opened_by_name: string;
    opened_at: string;
    closed_by_name: string | null;
    closed_at: string | null;
    opening_cash_cents: number;
    cash_inflow_cents: number;
    expected_cash_cents: number;
    expected_tickets: number;
    expected_ticket_amount_cents: number;
    movement_count: number;
    last_audit: CashAuditItem | null;
};

type CashMovementItem = {
    id: number;
    code: string;
    type: string;
    cash_session_id: number;
    pensioner_code: string | null;
    pensioner_name: string | null;
    operator_name: string;
    description: string;
    amount_cents: number;
    ticket_count: number | null;
    service_date: string;
    recorded_at: string;
};

export default function CashIndex({
    activeSession,
    ticketValueCents,
    movements,
    closedSessions,
    filters,
}: {
    activeSession: CashSessionItem | null;
    ticketValueCents: number;
    movements: PaginatedResponse<CashMovementItem>;
    closedSessions: PaginatedResponse<CashSessionItem>;
    filters: {
        q: string;
        type: string;
        cash_session_id: string;
        from: string;
        to: string;
    };
}) {
    const { auth } = usePage().props;
    const dining = auth.dining;

    const [openModal, setOpenModal] = useState(false);
    const [auditModal, setAuditModal] = useState<'audit' | 'close' | null>(
        null,
    );
    const [auditSessionId, setAuditSessionId] = useState<number | null>(null);
    const [ticketModal, setTicketModal] = useState(false);

    const [openingCash, setOpeningCash] = useState('0.00');
    const [countedCash, setCountedCash] = useState(
        centsToInput(activeSession?.expected_cash_cents ?? 0),
    );
    const [countedTickets, setCountedTickets] = useState(
        String(activeSession?.expected_tickets ?? 0),
    );
    const [ticketValueInput, setTicketValueInput] = useState(
        centsToInput(ticketValueCents),
    );

    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    const [filterState, setFilterState] = useState(filters);

    function submitOpen(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});
        router.post(
            openCash.url(),
            { opening_cash_cents: solesToCents(openingCash) },
            {
                preserveScroll: true,
                onError: (err) => setErrors(err),
                onSuccess: () => {
                    setOpenModal(false);
                    setOpeningCash('0.00');
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    function openAuditDialog(mode: 'audit' | 'close') {
        if (!activeSession) {
            return;
        }
        setErrors({});
        setAuditSessionId(activeSession.id);
        setCountedCash(centsToInput(activeSession.expected_cash_cents));
        setCountedTickets(String(activeSession.expected_tickets));
        setAuditModal(mode);
    }

    function submitAudit(event: FormEvent) {
        event.preventDefault();
        if (!auditModal || auditSessionId === null) {
            return;
        }
        setProcessing(true);
        setErrors({});
        const url = auditModal === 'close' ? closeCash.url() : auditCash.url();
        router.post(
            url,
            {
                cash_session_id: auditSessionId,
                counted_cash_cents: solesToCents(countedCash),
                counted_tickets:
                    countedTickets.trim() === ''
                        ? null
                        : Number.parseInt(countedTickets, 10),
            },
            {
                preserveScroll: true,
                onError: (err) => setErrors(err),
                onSuccess: () => {
                    setAuditModal(null);
                    setAuditSessionId(null);
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    function submitTicketValue(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});
        router.patch(
            updateTicketValue.url(),
            { ticket_value_cents: solesToCents(ticketValueInput) },
            {
                preserveScroll: true,
                onError: (err) => setErrors(err),
                onSuccess: () => setTicketModal(false),
                onFinish: () => setProcessing(false),
            },
        );
    }

    function applyFilters(event: FormEvent) {
        event.preventDefault();
        const query: Record<string, string> = {};
        if (filterState.q.trim() !== '') {
            query.q = filterState.q.trim();
        }
        if (filterState.type) {
            query.type = filterState.type;
        }
        if (filterState.from) {
            query.from = filterState.from;
        }
        if (filterState.to) {
            query.to = filterState.to;
        }
        router.get(cashIndex.url({ query }), {}, { preserveState: true });
    }

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 px-4 pt-8 pb-12 sm:px-6">
            <Head title="Caja" />

            <DiningPageHeader
                icon={Wallet}
                eyebrow="Comedor · Caja y balances"
                title="Caja del comedor"
                description={
                    <>
                        Valor actual del ticket:{' '}
                        <strong className="font-mono text-foreground">
                            {formatCents(ticketValueCents)}
                        </strong>
                    </>
                }
                badges={
                    <CashStatusBadge
                        open={activeSession !== null}
                        sessionId={activeSession?.id}
                    />
                }
                actions={
                    <>
                        {dining.canManageCash && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setTicketValueInput(
                                        centsToInput(ticketValueCents),
                                    );
                                    setErrors({});
                                    setTicketModal(true);
                                }}
                            >
                                <Ticket className="size-4" />
                                Valor del ticket
                            </Button>
                        )}
                        {dining.canOperateCash && !activeSession && (
                            <Button
                                type="button"
                                onClick={() => {
                                    setErrors({});
                                    setOpenModal(true);
                                }}
                            >
                                <DoorOpen className="size-4" />
                                Abrir turno
                            </Button>
                        )}
                        {dining.canOperateCash && activeSession && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => openAuditDialog('audit')}
                                >
                                    <Calculator className="size-4" />
                                    Registrar balance
                                </Button>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    onClick={() => openAuditDialog('close')}
                                >
                                    <DoorClosed className="size-4" />
                                    Cerrar turno
                                </Button>
                            </>
                        )}
                    </>
                }
            />

            {activeSession && (
                <section className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard
                        label="Apertura"
                        value={formatCents(activeSession.opening_cash_cents)}
                        valueClassName="font-mono text-2xl"
                        detail={`${activeSession.opened_by_name} · ${formatDateTime(activeSession.opened_at)}`}
                    />
                    <StatCard
                        label="Efectivo esperado"
                        value={formatCents(activeSession.expected_cash_cents)}
                        valueClassName="font-mono text-2xl"
                        detail={`${activeSession.movement_count} movimientos en turno`}
                    />
                    <StatCard
                        label="Tickets esperados"
                        value={activeSession.expected_tickets}
                        valueClassName="font-mono text-2xl"
                        detail={`Equivalente: ${formatCents(activeSession.expected_ticket_amount_cents)}`}
                    />
                    <StatCard
                        label="Último balance"
                        value={
                            activeSession.last_audit
                                ? formatCents(
                                      activeSession.last_audit.cash_diff_cents,
                                  )
                                : undefined
                        }
                        valueClassName={cn(
                            'font-mono text-2xl',
                            activeSession.last_audit?.cash_diff_cents === 0
                                ? 'text-success'
                                : 'text-warning',
                        )}
                        detail={
                            activeSession.last_audit
                                ? `Dif. tickets: ${activeSession.last_audit.ticket_diff} · ${formatDateTime(activeSession.last_audit.audited_at)}`
                                : undefined
                        }
                    >
                        {!activeSession.last_audit && (
                            <p className="mt-2 text-sm text-muted-foreground">
                                Aún sin balances registrados
                            </p>
                        )}
                    </StatCard>
                </section>
            )}

            <section className="space-y-4 rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm sm:p-8">
                <h2 className="text-lg font-semibold text-foreground">
                    Movimientos de Caja
                </h2>

                <form
                    onSubmit={applyFilters}
                    className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5"
                >
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={filterState.q}
                            onChange={(event) =>
                                setFilterState((c) => ({
                                    ...c,
                                    q: event.target.value,
                                }))
                            }
                            placeholder="Código, pensionista..."
                            className="pl-9"
                        />
                    </div>
                    <Select
                        value={filterState.type || 'all'}
                        onValueChange={(value) =>
                            setFilterState((c) => ({
                                ...c,
                                type: value === 'all' ? '' : value,
                            }))
                        }
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="Tipo de movimiento" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos los tipos</SelectItem>
                            <SelectItem value="opening">Apertura</SelectItem>
                            <SelectItem value="ticket_credit">
                                Abono por tickets
                            </SelectItem>
                            <SelectItem value="cash_payment">
                                Pago en efectivo
                            </SelectItem>
                            <SelectItem value="closing">Cierre</SelectItem>
                        </SelectContent>
                    </Select>
                    <Input
                        type="date"
                        value={filterState.from}
                        onChange={(event) =>
                            setFilterState((c) => ({
                                ...c,
                                from: event.target.value,
                            }))
                        }
                    />
                    <Input
                        type="date"
                        value={filterState.to}
                        onChange={(event) =>
                            setFilterState((c) => ({
                                ...c,
                                to: event.target.value,
                            }))
                        }
                    />
                    <Button type="submit" variant="outline">
                        Filtrar
                    </Button>
                </form>

                <div className="overflow-hidden rounded-xl border border-state-secondary-border">
                    <Table>
                        <TableHeader className="bg-state-secondary">
                            <TableRow>
                                <TableHead>Código</TableHead>
                                <TableHead>Fecha</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead>Descripción</TableHead>
                                <TableHead>Operador</TableHead>
                                <TableHead className="text-right">
                                    Monto
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {movements.data.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="h-24 text-center text-muted-foreground"
                                    >
                                        Sin movimientos registrados.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                movements.data.map((mov) => (
                                    <TableRow key={mov.id}>
                                        <TableCell className="font-mono text-xs font-semibold text-primary">
                                            {mov.code}
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            <div>
                                                {formatDate(mov.service_date)}
                                            </div>
                                            <div className="text-muted-foreground">
                                                Turno #{mov.cash_session_id}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            <Badge variant="outline">
                                                {MOVEMENT_TYPE_LABELS[
                                                    mov.type
                                                ] ?? mov.type}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            <div>{mov.description}</div>
                                            {mov.ticket_count !== null && (
                                                <div className="text-muted-foreground">
                                                    {mov.ticket_count} tickets
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {mov.operator_name}
                                        </TableCell>
                                        <TableCell className="text-right font-mono font-semibold">
                                            {formatCents(mov.amount_cents)}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </div>
                <DiningPagination
                    meta={movements.meta}
                    links={movements.links}
                />
            </section>

            <section className="space-y-4 rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm sm:p-8">
                <h2 className="text-lg font-semibold text-foreground">
                    Turnos cerrados
                </h2>
                <div className="overflow-hidden rounded-xl border border-state-secondary-border">
                    <Table>
                        <TableHeader className="bg-state-secondary">
                            <TableRow>
                                <TableHead>Turno</TableHead>
                                <TableHead>Apertura / Cierre</TableHead>
                                <TableHead>Tickets</TableHead>
                                <TableHead className="text-right">
                                    Esperado
                                </TableHead>
                                <TableHead className="text-right">
                                    Contado
                                </TableHead>
                                <TableHead className="text-right">
                                    Diferencia
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {closedSessions.data.length === 0 ? (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="h-24 text-center text-muted-foreground"
                                    >
                                        Aún no hay turnos cerrados.
                                    </TableCell>
                                </TableRow>
                            ) : (
                                closedSessions.data.map((session) => (
                                    <TableRow key={session.id}>
                                        <TableCell className="font-mono text-xs font-semibold">
                                            #{session.id}
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            <div>
                                                Abrió: {session.opened_by_name}{' '}
                                                (
                                                {formatDateTime(
                                                    session.opened_at,
                                                )}
                                                )
                                            </div>
                                            <div className="text-muted-foreground">
                                                Cerró: {session.closed_by_name}{' '}
                                                (
                                                {formatDateTime(
                                                    session.closed_at,
                                                )}
                                                )
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            {session.expected_tickets} esp. /{' '}
                                            {session.last_audit
                                                ?.counted_tickets ?? 0}{' '}
                                            cont.
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs">
                                            {formatCents(
                                                session.expected_cash_cents,
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs">
                                            {formatCents(
                                                session.last_audit
                                                    ?.counted_cash_cents ?? 0,
                                            )}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs font-semibold">
                                            <span
                                                className={cn(
                                                    (session.last_audit
                                                        ?.cash_diff_cents ??
                                                        0) === 0
                                                        ? 'text-success'
                                                        : 'text-destructive dark:text-destructive-foreground',
                                                )}
                                            >
                                                {formatCents(
                                                    session.last_audit
                                                        ?.cash_diff_cents ?? 0,
                                                )}
                                            </span>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </div>
                <DiningPagination
                    meta={closedSessions.meta}
                    links={closedSessions.links}
                />
            </section>

            <Dialog open={openModal} onOpenChange={setOpenModal}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Abrir turno de Caja</DialogTitle>
                        <DialogDescription>
                            Ingresa el monto de efectivo inicial con el que abre
                            la caja.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitOpen} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="opening-cash">
                                Efectivo inicial (S/)
                            </Label>
                            <Input
                                id="opening-cash"
                                type="number"
                                step="0.01"
                                min="0"
                                value={openingCash}
                                onChange={(event) =>
                                    setOpeningCash(event.target.value)
                                }
                                required
                            />
                            <InputError message={errors.opening_cash_cents} />
                            <InputError message={errors.cash} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpenModal(false)}
                            >
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Abrir turno
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={auditModal !== null}
                onOpenChange={(isOpen) => !isOpen && setAuditModal(null)}
            >
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {auditModal === 'close'
                                ? 'Cerrar y registrar balance de Caja'
                                : 'Registrar balance de Caja'}
                        </DialogTitle>
                        <DialogDescription>
                            Ingresa el conteo físico de efectivo y tickets.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitAudit} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="counted-cash">
                                Efectivo contado (S/)
                            </Label>
                            <Input
                                id="counted-cash"
                                type="number"
                                step="0.01"
                                min="0"
                                value={countedCash}
                                onChange={(event) =>
                                    setCountedCash(event.target.value)
                                }
                                required
                            />
                            <InputError message={errors.counted_cash_cents} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="counted-tickets">
                                Tickets físicos contados
                            </Label>
                            <Input
                                id="counted-tickets"
                                type="number"
                                min="0"
                                value={countedTickets}
                                onChange={(event) =>
                                    setCountedTickets(event.target.value)
                                }
                            />
                            <InputError message={errors.counted_tickets} />
                            <InputError message={errors.cash_session_id} />
                            <InputError message={errors.cash} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setAuditModal(null)}
                            >
                                Cancelar
                            </Button>
                            <Button
                                type="submit"
                                variant={
                                    auditModal === 'close'
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={processing}
                            >
                                {auditModal === 'close'
                                    ? 'Confirmar cierre'
                                    : 'Guardar balance'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={ticketModal} onOpenChange={setTicketModal}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Actualizar valor del ticket</DialogTitle>
                        <DialogDescription>
                            Define el monto en soles equivalente a cada ticket
                            físico.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitTicketValue} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="ticket-value">
                                Valor del ticket (S/)
                            </Label>
                            <Input
                                id="ticket-value"
                                type="number"
                                step="0.01"
                                min="0.01"
                                value={ticketValueInput}
                                onChange={(event) =>
                                    setTicketValueInput(event.target.value)
                                }
                                required
                            />
                            <InputError message={errors.ticket_value_cents} />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setTicketModal(false)}
                            >
                                Cancelar
                            </Button>
                            <Button type="submit" disabled={processing}>
                                Guardar valor
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

CashIndex.layout = {
    breadcrumbs: [
        {
            title: 'Caja',
            href: cashIndex(),
        },
    ],
};
