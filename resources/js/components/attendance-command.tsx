import { router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ClipboardCheck,
    LoaderCircle,
    Plus,
    RefreshCw,
    Search,
    Trash2,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import {
    lookup as lookupAttendance,
    store as storeAttendance,
} from '@/actions/App/Http/Controllers/Web/Dining/AttendanceController';
import {
    parsePortions,
    QuantityStepper,
} from '@/components/dining/quantity-stepper';
import {
    BalanceAmount,
    CashStatusBadge,
    FingerprintStatusBadge,
} from '@/components/dining/status-badges';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Combobox,
    ComboboxContent,
    ComboboxEmpty,
    ComboboxInput,
    ComboboxItem,
    ComboboxList,
} from '@/components/ui/combobox';
import {
    CommandDialog,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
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
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import {
    centsToInput,
    formatCents,
    generateUuid,
    MEAL_LABELS,
    MENU_TYPE_LABELS,
    solesToCents,
    SOURCE_LABELS,
} from '@/lib/dining';

export type LookupPensioner = {
    id: number;
    code: string;
    full_name: string;
    dni?: string | null;
    phone?: string | null;
    active?: boolean;
    fingerprint_enrolled?: boolean;
    balance_cents: number;
};

type AttendanceSource = 'manual_search' | 'biometric_match';

type AttendanceContext = {
    ticket_value_cents: number;
    breakfast_price_cents: number;
    lunch_price_cents: number;
    cash_open: boolean;
};

type DraftItem = {
    meal: 'breakfast' | 'lunch';
    menu_type: 'economic' | 'special';
    portions: string;
    special_price_soles: string;
};

type AddedConsumptionItem = {
    key: string;
    meal: 'breakfast' | 'lunch';
    menu_type: 'economic' | 'special';
    portions: string;
    unit_price_cents: number;
};

const OPEN_EVENT = 'open-attendance-command';
const OPEN_BIOMETRIC_EVENT = 'open-attendance-biometric';

export function openAttendanceCommand(): void {
    window.dispatchEvent(new CustomEvent(OPEN_EVENT));
}

export function openBiometricAttendance(
    pensioner: LookupPensioner,
    context?: AttendanceContext,
): void {
    window.dispatchEvent(
        new CustomEvent(OPEN_BIOMETRIC_EVENT, {
            detail: { pensioner, context },
        }),
    );
}

export function AttendanceCommand() {
    const { auth } = usePage().props;
    const dining = auth.dining;
    const canRegister = dining?.canRegisterAttendance ?? false;

    const sheetContainerRef = useRef<HTMLDivElement | null>(null);

    const [commandOpen, setCommandOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [searchStatus, setSearchStatus] = useState<
        'idle' | 'loading' | 'success' | 'error'
    >('idle');
    const [searchError, setSearchError] = useState<string | null>(null);
    const [searchAttempt, setSearchAttempt] = useState(0);
    const [pensioners, setPensioners] = useState<LookupPensioner[]>([]);
    const [context, setContext] = useState<AttendanceContext>({
        ticket_value_cents: 0,
        breakfast_price_cents: 0,
        lunch_price_cents: 0,
        cash_open: false,
    });

    const [selectedPensioner, setSelectedPensioner] =
        useState<LookupPensioner | null>(null);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [idempotencyKey, setIdempotencyKey] = useState<string>(() =>
        generateUuid(),
    );
    const [source, setSource] = useState<AttendanceSource>('manual_search');
    const [ticketsCount, setTicketsCount] = useState('0');
    const [hasThirdPartyPickup, setHasThirdPartyPickup] = useState(false);
    const [pickedUpBy, setPickedUpBy] = useState('');
    const [pickupOptions, setPickupOptions] = useState<LookupPensioner[]>([]);
    const [pickupLoading, setPickupLoading] = useState(false);
    const [pickupError, setPickupError] = useState<string | null>(null);
    const [draftItem, setDraftItem] = useState<DraftItem>({
        meal: 'lunch',
        menu_type: 'economic',
        portions: '1',
        special_price_soles: '0.00',
    });
    const [items, setItems] = useState<AddedConsumptionItem[]>([]);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function openSheetFor(
        pensioner: LookupPensioner,
        detectedSource: AttendanceSource,
        nextContext: AttendanceContext = context,
    ) {
        setSelectedPensioner(pensioner);
        setCommandOpen(false);
        setSearch('');
        setIdempotencyKey(generateUuid());
        setSource(detectedSource);
        setTicketsCount('0');
        setHasThirdPartyPickup(false);
        setPickedUpBy('');
        setErrors({});
        setDraftItem({
            meal: 'lunch',
            menu_type: 'economic',
            portions: '1',
            special_price_soles: centsToInput(nextContext.lunch_price_cents),
        });
        setItems([]);
        setSheetOpen(true);
    }

    useEffect(() => {
        if (!canRegister) {
            return;
        }

        function onKeyDown(event: KeyboardEvent) {
            if (
                (event.key === 'k' || event.key === 'K') &&
                (event.metaKey || event.ctrlKey)
            ) {
                event.preventDefault();
                setCommandOpen((open) => !open);
            }
        }

        function onCustomOpen() {
            setCommandOpen(true);
        }

        function onBiometricOpen(event: Event) {
            const detail = (
                event as CustomEvent<{
                    pensioner: LookupPensioner;
                    context?: AttendanceContext;
                }>
            ).detail;
            if (!detail?.pensioner) {
                return;
            }
            const nextContext = detail.context ?? context;
            if (detail.context) {
                setContext(detail.context);
            }
            openSheetFor(detail.pensioner, 'biometric_match', nextContext);
        }

        window.addEventListener('keydown', onKeyDown);
        window.addEventListener(OPEN_EVENT, onCustomOpen);
        window.addEventListener(OPEN_BIOMETRIC_EVENT, onBiometricOpen);

        return () => {
            window.removeEventListener('keydown', onKeyDown);
            window.removeEventListener(OPEN_EVENT, onCustomOpen);
            window.removeEventListener(OPEN_BIOMETRIC_EVENT, onBiometricOpen);
        };
    }, [canRegister, context]);

    useEffect(() => {
        if (!canRegister || !commandOpen) {
            return;
        }

        const controller = new AbortController();
        setSearchStatus('loading');
        setSearchError(null);
        setPensioners([]);

        const timer = window.setTimeout(
            async () => {
                try {
                    const url = lookupAttendance.url({
                        query: search.trim() ? { q: search.trim() } : undefined,
                    });
                    const response = await fetch(url, {
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });
                    if (!response.ok) {
                        if (!controller.signal.aborted) {
                            setPensioners([]);
                            setSearchError(
                                'No se pudo cargar el listado de pensionistas. Intenta nuevamente.',
                            );
                            setSearchStatus('error');
                        }
                        return;
                    }
                    const payload = (await response.json()) as {
                        pensioners: LookupPensioner[];
                        context: AttendanceContext;
                    };
                    if (!controller.signal.aborted) {
                        setPensioners(payload.pensioners);
                        setContext(payload.context);
                        setSearchStatus('success');
                    }
                } catch {
                    if (!controller.signal.aborted) {
                        setPensioners([]);
                        setSearchError(
                            'No se pudo conectar para buscar pensionistas. Verifica tu conexión e intenta nuevamente.',
                        );
                        setSearchStatus('error');
                    }
                }
            },
            search.trim() === '' ? 0 : 150,
        );

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [canRegister, commandOpen, search, searchAttempt]);

    useEffect(() => {
        if (!canRegister || !sheetOpen || !hasThirdPartyPickup) {
            return;
        }

        const controller = new AbortController();
        setPickupLoading(true);
        setPickupError(null);
        setPickupOptions([]);

        const timer = window.setTimeout(
            async () => {
                try {
                    const query: Record<string, string | number> = {
                        include_inactive: 1,
                    };
                    if (pickedUpBy.trim() !== '') {
                        query.q = pickedUpBy.trim();
                    }
                    const response = await fetch(
                        lookupAttendance.url({ query }),
                        {
                            headers: { Accept: 'application/json' },
                            signal: controller.signal,
                        },
                    );
                    if (!response.ok) {
                        if (!controller.signal.aborted) {
                            setPickupOptions([]);
                            setPickupError(
                                'No se pudieron cargar coincidencias. Puedes escribir el nombre manualmente.',
                            );
                        }
                        return;
                    }
                    const payload = (await response.json()) as {
                        pensioners: LookupPensioner[];
                    };
                    if (!controller.signal.aborted) {
                        setPickupOptions(payload.pensioners);
                    }
                } catch {
                    if (!controller.signal.aborted) {
                        setPickupOptions([]);
                        setPickupError(
                            'No se pudieron cargar coincidencias. Puedes escribir el nombre manualmente.',
                        );
                    }
                } finally {
                    if (!controller.signal.aborted) {
                        setPickupLoading(false);
                    }
                }
            },
            pickedUpBy.trim() === '' ? 0 : 150,
        );

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [canRegister, sheetOpen, hasThirdPartyPickup, pickedUpBy]);

    if (!canRegister) {
        return null;
    }

    const totalConsumptionCents = items.reduce((sum, item) => {
        const parsed = parsePortions(item.portions);
        return (
            sum +
            (parsed !== null && parsed > 0 ? parsed : 0) * item.unit_price_cents
        );
    }, 0);

    const parsedDraftPortions = parsePortions(draftItem.portions);
    const draftPortionsIsZero = parsedDraftPortions === 0;

    const parsedTickets = Math.max(
        0,
        Number.parseInt(ticketsCount || '0', 10) || 0,
    );
    const totalCreditCents = parsedTickets * context.ticket_value_cents;
    const projectedBalanceCents = selectedPensioner
        ? selectedPensioner.balance_cents +
          totalCreditCents -
          totalConsumptionCents
        : 0;

    function updateDraftPortionsInput(raw: string) {
        setDraftItem((current) => ({ ...current, portions: raw }));
        const parsed = parsePortions(raw);
        if (parsed === 0) {
            setErrors((current) => ({
                ...current,
                draft_portions: 'La cantidad debe ser mayor a 0.',
            }));
        } else {
            setErrors((current) => {
                if (!current.draft_portions) {
                    return current;
                }
                const next = { ...current };
                delete next.draft_portions;
                return next;
            });
        }
    }

    function addDraftConsumption() {
        const portionsToAdd = parsePortions(draftItem.portions);

        if (portionsToAdd === null || portionsToAdd < 1) {
            setErrors((current) => ({
                ...current,
                draft_portions: 'La cantidad debe ser mayor a 0.',
            }));
            return;
        }

        const unitPriceCents =
            draftItem.menu_type === 'special'
                ? solesToCents(draftItem.special_price_soles)
                : draftItem.meal === 'breakfast'
                  ? context.breakfast_price_cents
                  : context.lunch_price_cents;

        if (unitPriceCents < 1) {
            setErrors((current) => ({
                ...current,
                items: 'Ingresa un precio unitario válido mayor a S/ 0.00.',
            }));
            return;
        }

        const key = `${draftItem.meal}:${draftItem.menu_type}:${unitPriceCents}`;

        setErrors((current) => {
            const next = { ...current };
            delete next.items;
            delete next.draft_portions;
            delete next[`item.${key}`];
            delete next[`item.${key}.portions`];
            return next;
        });

        setItems((current) => {
            const existingIndex = current.findIndex(
                (entry) => entry.key === key,
            );
            if (existingIndex !== -1) {
                return current.map((entry, idx) => {
                    if (idx !== existingIndex) {
                        return entry;
                    }
                    const currentCount = Math.max(
                        0,
                        parsePortions(entry.portions) ?? 0,
                    );
                    return {
                        ...entry,
                        portions: String(currentCount + portionsToAdd),
                    };
                });
            }

            return [
                ...current,
                {
                    key,
                    meal: draftItem.meal,
                    menu_type: draftItem.menu_type,
                    portions: String(portionsToAdd),
                    unit_price_cents: unitPriceCents,
                },
            ];
        });

        setDraftItem((current) => ({ ...current, portions: '1' }));
    }

    function updateAddedItemPortions(key: string, raw: string) {
        setItems((current) =>
            current.map((entry) =>
                entry.key === key ? { ...entry, portions: raw } : entry,
            ),
        );
        setErrors((current) => {
            const next = { ...current };
            delete next.items;
            delete next[`item.${key}`];
            delete next[`item.${key}.portions`];
            return next;
        });
    }

    function removeAddedItem(key: string) {
        setItems((current) => current.filter((entry) => entry.key !== key));
        const rowPath = `item.${key}`;
        setErrors((current) =>
            Object.fromEntries(
                Object.entries(current).filter(
                    ([path]) =>
                        path !== rowPath && !path.startsWith(`${rowPath}.`),
                ),
            ),
        );
    }

    const orderedItems = [
        ...items.filter((entry) => entry.menu_type === 'economic'),
        ...items.filter((entry) => entry.menu_type === 'special'),
    ];

    const hasInvalidAddedItem = orderedItems.some((item) => {
        const parsed = parsePortions(item.portions);
        return parsed === null || parsed < 1;
    });

    function submitAttendance(event: FormEvent) {
        event.preventDefault();
        if (!selectedPensioner) {
            return;
        }

        if (draftPortionsIsZero) {
            setErrors({
                draft_portions: 'La cantidad debe ser mayor a 0.',
            });
            return;
        }

        if (hasInvalidAddedItem) {
            setErrors({
                items: 'Todas las cantidades de consumo deben ser mayores a 0.',
            });
            return;
        }

        const trimmedPickup = pickedUpBy.trim();
        if (hasThirdPartyPickup && trimmedPickup.length < 2) {
            setErrors({
                picked_up_by:
                    'Selecciona un pensionista o escribe al menos 2 caracteres.',
            });
            return;
        }

        setProcessing(true);
        setErrors({});

        router.post(
            storeAttendance.url(),
            {
                idempotency_key: idempotencyKey,
                pensioner_id: selectedPensioner.id,
                source,
                tickets_count: parsedTickets,
                picked_up_by:
                    hasThirdPartyPickup && trimmedPickup !== ''
                        ? trimmedPickup
                        : null,
                items: orderedItems.map((item) => ({
                    meal: item.meal,
                    menu_type: item.menu_type,
                    portions: parsePortions(item.portions) ?? 1,
                    unit_price_cents:
                        item.menu_type === 'special'
                            ? item.unit_price_cents
                            : null,
                })),
            },
            {
                preserveScroll: true,
                onError: (err) => {
                    const mappedErrors: Record<string, string> = {};

                    for (const [path, message] of Object.entries(err)) {
                        const match = /^items\.(\d+)(\..+)?$/.exec(path);
                        if (match) {
                            const [, index, field = ''] = match;
                            const entry = orderedItems[Number(index)];
                            if (entry) {
                                mappedErrors[`item.${entry.key}${field}`] =
                                    message;
                                continue;
                            }
                        }

                        mappedErrors[path] = message;
                    }

                    setErrors(mappedErrors);
                },
                onSuccess: () => {
                    setIdempotencyKey(generateUuid());
                    setSheetOpen(false);
                    setSelectedPensioner(null);
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    const normalizedTypedPickup = pickedUpBy.trim();
    const hasExactPickupMatch = pickupOptions.some(
        (option) =>
            option.full_name.toLowerCase() ===
            normalizedTypedPickup.toLowerCase(),
    );

    return (
        <>
            <Button
                type="button"
                variant="outline"
                size="sm"
                aria-label="Buscar pensionista"
                onClick={() => setCommandOpen(true)}
                className="h-8 gap-2 border-state-secondary-border bg-state-secondary/60 px-2.5 text-muted-foreground hover:bg-state-primary hover:text-foreground sm:w-64 sm:justify-between"
            >
                <span className="flex items-center gap-2 truncate">
                    <Search className="size-3.5 shrink-0" aria-hidden="true" />
                    <span className="sr-only truncate text-xs sm:not-sr-only sm:inline">
                        Buscar pensionista...
                    </span>
                </span>
                <kbd
                    aria-hidden="true"
                    className="pointer-events-none hidden h-5 items-center gap-0.5 rounded border border-border bg-card px-1.5 font-mono text-[10px] font-medium text-muted-foreground sm:inline-flex"
                >
                    Ctrl K
                </kbd>
            </Button>

            <CommandDialog
                open={commandOpen}
                onOpenChange={setCommandOpen}
                title="Buscar pensionista"
                description="Busca por nombre, código, DNI o teléfono para registrar una atención."
                commandProps={{ shouldFilter: false }}
            >
                <CommandInput
                    value={search}
                    onValueChange={setSearch}
                    placeholder="Buscar pensionista por nombre, código o DNI..."
                />
                <CommandList>
                    {searchStatus === 'loading' ? (
                        <div
                            role="status"
                            aria-live="polite"
                            className="flex items-center justify-center gap-2 py-8 text-sm text-muted-foreground"
                        >
                            <LoaderCircle
                                className="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            Buscando pensionistas...
                        </div>
                    ) : searchStatus === 'error' ? (
                        <div
                            role="alert"
                            className="flex flex-col items-center justify-center gap-3 px-4 py-8 text-center"
                        >
                            <div className="flex items-center gap-2 text-sm text-destructive">
                                <AlertCircle
                                    className="size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>
                                    {searchError ??
                                        'No se pudo cargar el listado de pensionistas.'}
                                </span>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setSearchAttempt((attempt) => attempt + 1)
                                }
                            >
                                <RefreshCw
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                                Reintentar
                            </Button>
                        </div>
                    ) : searchStatus === 'success' &&
                      pensioners.length === 0 ? (
                        <CommandEmpty>
                            No se encontraron pensionistas activos.
                        </CommandEmpty>
                    ) : searchStatus === 'success' ? (
                        <CommandGroup heading="Pensionistas activos">
                            {pensioners.map((pensioner) => (
                                <CommandItem
                                    key={pensioner.id}
                                    value={`${pensioner.full_name} ${pensioner.code} ${pensioner.dni ?? ''}`}
                                    onSelect={() =>
                                        openSheetFor(pensioner, 'manual_search')
                                    }
                                    className="flex items-center justify-between gap-3 py-2.5"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-foreground">
                                            {pensioner.full_name}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {pensioner.code}
                                            {pensioner.dni
                                                ? ` · DNI: ${pensioner.dni}`
                                                : ''}
                                            {pensioner.fingerprint_enrolled ===
                                            true
                                                ? ' · Huella'
                                                : ''}
                                        </p>
                                    </div>
                                    <BalanceAmount
                                        cents={pensioner.balance_cents}
                                        className="shrink-0 text-xs"
                                    />
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    ) : null}
                </CommandList>
            </CommandDialog>

            <Sheet open={sheetOpen} onOpenChange={setSheetOpen}>
                <SheetContent
                    side="right"
                    className="flex w-full flex-col gap-0 p-0 sm:max-w-xl"
                >
                    <div
                        ref={sheetContainerRef}
                        className="flex min-h-0 flex-1 flex-col"
                    >
                        <SheetHeader className="border-b border-state-secondary-border px-6 py-5">
                            <div className="flex flex-wrap items-center gap-2 pr-6">
                                <span className="flex size-8 items-center justify-center rounded-lg bg-primary text-primary-foreground">
                                    <ClipboardCheck className="size-4" />
                                </span>
                                <SheetTitle>Registrar atención</SheetTitle>
                                <CashStatusBadge open={context.cash_open} />
                                <Badge
                                    variant="outline"
                                    className="border-info-border bg-info-surface text-info"
                                >
                                    {SOURCE_LABELS[source] ?? source}
                                </Badge>
                            </div>
                            <SheetDescription>
                                Desayuno{' '}
                                {formatCents(context.breakfast_price_cents)} ·
                                Almuerzo{' '}
                                {formatCents(context.lunch_price_cents)} ·
                                Ticket {formatCents(context.ticket_value_cents)}
                            </SheetDescription>
                        </SheetHeader>

                        {selectedPensioner && (
                            <form
                                onSubmit={submitAttendance}
                                className="flex min-h-0 flex-1 flex-col"
                            >
                                <div className="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-state-primary-border bg-state-primary/40 p-4">
                                        <div className="min-w-0 space-y-1">
                                            {typeof selectedPensioner.fingerprint_enrolled ===
                                                'boolean' && (
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <FingerprintStatusBadge
                                                        enrolled={
                                                            selectedPensioner.fingerprint_enrolled
                                                        }
                                                    />
                                                </div>
                                            )}
                                            <p className="text-sm font-semibold text-foreground">
                                                {selectedPensioner.full_name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Código: {selectedPensioner.code}
                                                {selectedPensioner.dni !==
                                                undefined
                                                    ? ` · DNI: ${selectedPensioner.dni ?? 'No registrado'}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="text-right">
                                            <p className="text-xs text-muted-foreground">
                                                Saldo actual
                                            </p>
                                            <p className="text-lg">
                                                <BalanceAmount
                                                    cents={
                                                        selectedPensioner.balance_cents
                                                    }
                                                />
                                            </p>
                                        </div>
                                    </div>

                                    <div className="space-y-3">
                                        <div className="flex items-center justify-between">
                                            <Label>Consumos</Label>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={addDraftConsumption}
                                            >
                                                <Plus className="size-4" />
                                                Agregar consumo
                                            </Button>
                                        </div>

                                        <div className="space-y-3 rounded-xl border border-state-secondary-border bg-state-secondary/30 p-3.5">
                                            <div className="grid grid-cols-2 gap-3">
                                                <div className="grid gap-1">
                                                    <Label className="text-xs">
                                                        Comida
                                                    </Label>
                                                    <Select
                                                        value={draftItem.meal}
                                                        onValueChange={(
                                                            value,
                                                        ) => {
                                                            const nextMeal =
                                                                value as
                                                                    | 'breakfast'
                                                                    | 'lunch';
                                                            setDraftItem(
                                                                (current) => ({
                                                                    ...current,
                                                                    meal: nextMeal,
                                                                    special_price_soles:
                                                                        centsToInput(
                                                                            nextMeal ===
                                                                                'breakfast'
                                                                                ? context.breakfast_price_cents
                                                                                : context.lunch_price_cents,
                                                                        ),
                                                                }),
                                                            );
                                                        }}
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="breakfast">
                                                                Desayuno
                                                            </SelectItem>
                                                            <SelectItem value="lunch">
                                                                Almuerzo
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                                <div className="grid gap-1">
                                                    <Label className="text-xs">
                                                        Tipo de menú
                                                    </Label>
                                                    <Select
                                                        value={
                                                            draftItem.menu_type
                                                        }
                                                        onValueChange={(
                                                            value,
                                                        ) =>
                                                            setDraftItem(
                                                                (current) => ({
                                                                    ...current,
                                                                    menu_type:
                                                                        value as
                                                                            | 'economic'
                                                                            | 'special',
                                                                }),
                                                            )
                                                        }
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="economic">
                                                                Económico
                                                            </SelectItem>
                                                            <SelectItem value="special">
                                                                Especial
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                            </div>

                                            <div className="grid grid-cols-2 items-start gap-3">
                                                <div className="grid gap-1">
                                                    <Label className="text-xs">
                                                        Porciones
                                                    </Label>
                                                    <QuantityStepper
                                                        label="Porciones"
                                                        value={
                                                            draftItem.portions
                                                        }
                                                        onChange={
                                                            updateDraftPortionsInput
                                                        }
                                                        invalid={Boolean(
                                                            errors.draft_portions ||
                                                            draftPortionsIsZero,
                                                        )}
                                                    />
                                                    <InputError
                                                        message={
                                                            errors.draft_portions ||
                                                            (draftPortionsIsZero
                                                                ? 'La cantidad debe ser mayor a 0.'
                                                                : undefined)
                                                        }
                                                    />
                                                </div>
                                                <div className="grid gap-1">
                                                    <Label className="text-xs">
                                                        Precio unitario (S/)
                                                    </Label>
                                                    {draftItem.menu_type ===
                                                    'special' ? (
                                                        <Input
                                                            type="number"
                                                            step="0.10"
                                                            min="0.01"
                                                            value={
                                                                draftItem.special_price_soles
                                                            }
                                                            onChange={(event) =>
                                                                setDraftItem(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        special_price_soles:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                        />
                                                    ) : (
                                                        <Input
                                                            disabled
                                                            value={centsToInput(
                                                                draftItem.meal ===
                                                                    'breakfast'
                                                                    ? context.breakfast_price_cents
                                                                    : context.lunch_price_cents,
                                                            )}
                                                        />
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        {orderedItems.length > 0 && (
                                            <div className="divide-y divide-state-secondary-border overflow-hidden rounded-xl border border-state-secondary-border bg-card">
                                                {orderedItems.map((entry) => {
                                                    const entryPortions =
                                                        parsePortions(
                                                            entry.portions,
                                                        );
                                                    const entryInvalid =
                                                        entryPortions ===
                                                            null ||
                                                        entryPortions < 1;
                                                    const rowPath = `item.${entry.key}`;
                                                    const entryErrorId = `attendance-item-${entry.key}-error`;
                                                    const rowMessages =
                                                        Object.entries(errors)
                                                            .filter(
                                                                ([path]) =>
                                                                    path ===
                                                                        rowPath ||
                                                                    path.startsWith(
                                                                        `${rowPath}.`,
                                                                    ),
                                                            )
                                                            .map(
                                                                ([, message]) =>
                                                                    message,
                                                            );
                                                    if (
                                                        entryInvalid &&
                                                        !errors[
                                                            `${rowPath}.portions`
                                                        ]
                                                    ) {
                                                        rowMessages.push(
                                                            'La cantidad debe ser mayor a 0.',
                                                        );
                                                    }

                                                    return (
                                                        <div
                                                            key={entry.key}
                                                            className="space-y-1.5 px-3.5 py-2.5"
                                                            role="group"
                                                            aria-label={`${MEAL_LABELS[entry.meal]} · ${MENU_TYPE_LABELS[entry.menu_type]}`}
                                                            aria-describedby={
                                                                rowMessages.length >
                                                                0
                                                                    ? entryErrorId
                                                                    : undefined
                                                            }
                                                        >
                                                            <div className="flex flex-wrap items-center justify-between gap-3">
                                                                <div className="min-w-0">
                                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                                        <span className="text-sm font-medium text-foreground">
                                                                            {MEAL_LABELS[
                                                                                entry
                                                                                    .meal
                                                                            ] ??
                                                                                entry.meal}{' '}
                                                                            ·{' '}
                                                                            {MENU_TYPE_LABELS[
                                                                                entry
                                                                                    .menu_type
                                                                            ] ??
                                                                                entry.menu_type}
                                                                        </span>
                                                                        <Badge
                                                                            variant="outline"
                                                                            className="font-mono text-[11px]"
                                                                        >
                                                                            {formatCents(
                                                                                entry.unit_price_cents,
                                                                            )}
                                                                        </Badge>
                                                                    </div>
                                                                    <p className="font-mono text-xs text-muted-foreground">
                                                                        Subtotal:{' '}
                                                                        <strong className="text-foreground">
                                                                            {formatCents(
                                                                                (entryPortions !==
                                                                                    null &&
                                                                                entryPortions >
                                                                                    0
                                                                                    ? entryPortions
                                                                                    : 0) *
                                                                                    entry.unit_price_cents,
                                                                            )}
                                                                        </strong>
                                                                    </p>
                                                                </div>

                                                                <div className="flex items-center gap-1.5">
                                                                    <QuantityStepper
                                                                        compact
                                                                        value={
                                                                            entry.portions
                                                                        }
                                                                        onChange={(
                                                                            next,
                                                                        ) =>
                                                                            updateAddedItemPortions(
                                                                                entry.key,
                                                                                next,
                                                                            )
                                                                        }
                                                                        invalid={
                                                                            entryInvalid ||
                                                                            Boolean(
                                                                                errors[
                                                                                    `${rowPath}.portions`
                                                                                ],
                                                                            )
                                                                        }
                                                                    />
                                                                    <Button
                                                                        type="button"
                                                                        variant="ghost"
                                                                        size="icon"
                                                                        className="size-8 text-destructive hover:bg-destructive/10 dark:text-destructive-foreground"
                                                                        aria-label="Eliminar consumo"
                                                                        onClick={() =>
                                                                            removeAddedItem(
                                                                                entry.key,
                                                                            )
                                                                        }
                                                                    >
                                                                        <Trash2 className="size-4" />
                                                                    </Button>
                                                                </div>
                                                            </div>
                                                            {rowMessages.length >
                                                                0 && (
                                                                <div
                                                                    id={
                                                                        entryErrorId
                                                                    }
                                                                    role="alert"
                                                                >
                                                                    {[
                                                                        ...new Set(
                                                                            rowMessages,
                                                                        ),
                                                                    ].map(
                                                                        (
                                                                            message,
                                                                        ) => (
                                                                            <InputError
                                                                                key={
                                                                                    message
                                                                                }
                                                                                message={
                                                                                    message
                                                                                }
                                                                            />
                                                                        ),
                                                                    )}
                                                                </div>
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        )}
                                        <InputError message={errors.items} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="sheet-tickets">
                                            Tickets físicos recibidos
                                        </Label>
                                        <Input
                                            id="sheet-tickets"
                                            type="number"
                                            min={0}
                                            disabled={!context.cash_open}
                                            value={ticketsCount}
                                            onChange={(event) =>
                                                setTicketsCount(
                                                    event.target.value,
                                                )
                                            }
                                        />
                                        {!context.cash_open && (
                                            <p className="text-xs text-warning">
                                                Abre Caja para recibir tickets
                                                físicos.
                                            </p>
                                        )}
                                        <InputError
                                            message={errors.tickets_count}
                                        />
                                    </div>

                                    <div className="space-y-3 rounded-xl border border-state-secondary-border bg-state-secondary/30 p-4">
                                        <div className="flex items-center justify-between gap-3">
                                            <div className="space-y-0.5">
                                                <Label
                                                    htmlFor="sheet-pickup-switch"
                                                    className="cursor-pointer"
                                                >
                                                    Recogido por tercero
                                                </Label>
                                                <p className="text-xs text-muted-foreground">
                                                    Activa si otra persona
                                                    recoge el consumo por el
                                                    titular.
                                                </p>
                                            </div>
                                            <Switch
                                                id="sheet-pickup-switch"
                                                checked={hasThirdPartyPickup}
                                                onCheckedChange={(checked) => {
                                                    setHasThirdPartyPickup(
                                                        checked,
                                                    );
                                                    if (!checked) {
                                                        setPickedUpBy('');
                                                        setErrors((current) => {
                                                            const next = {
                                                                ...current,
                                                            };
                                                            delete next.picked_up_by;
                                                            return next;
                                                        });
                                                    }
                                                }}
                                            />
                                        </div>

                                        {hasThirdPartyPickup && (
                                            <div className="grid gap-2 pt-1">
                                                <Label htmlFor="sheet-pickup-combobox">
                                                    Persona que recoge
                                                </Label>
                                                <Combobox
                                                    value={
                                                        normalizedTypedPickup !==
                                                        ''
                                                            ? normalizedTypedPickup
                                                            : null
                                                    }
                                                    inputValue={pickedUpBy}
                                                    onInputValueChange={(
                                                        nextValue,
                                                    ) => {
                                                        setPickedUpBy(
                                                            nextValue,
                                                        );
                                                    }}
                                                    onValueChange={(
                                                        selectedValue,
                                                    ) => {
                                                        if (
                                                            typeof selectedValue ===
                                                            'string'
                                                        ) {
                                                            setPickedUpBy(
                                                                selectedValue,
                                                            );
                                                        } else {
                                                            setPickedUpBy('');
                                                        }
                                                    }}
                                                    filter={null}
                                                >
                                                    <ComboboxInput
                                                        id="sheet-pickup-combobox"
                                                        className="w-full bg-card"
                                                        placeholder="Buscar pensionista o escribir nombre..."
                                                        showClear={
                                                            pickedUpBy.length >
                                                            0
                                                        }
                                                    />
                                                    <ComboboxContent
                                                        container={
                                                            sheetContainerRef
                                                        }
                                                    >
                                                        <ComboboxList>
                                                            {pickupLoading ? (
                                                                <div className="flex items-center justify-center gap-2 py-4 text-xs text-muted-foreground">
                                                                    <LoaderCircle className="size-3.5 animate-spin" />
                                                                    Buscando...
                                                                </div>
                                                            ) : (
                                                                <>
                                                                    {pickupOptions.map(
                                                                        (
                                                                            person,
                                                                        ) => (
                                                                            <ComboboxItem
                                                                                key={
                                                                                    person.id
                                                                                }
                                                                                value={
                                                                                    person.full_name
                                                                                }
                                                                            >
                                                                                <div className="flex min-w-0 flex-1 items-center justify-between gap-2">
                                                                                    <div className="min-w-0">
                                                                                        <p className="truncate text-sm font-medium">
                                                                                            {
                                                                                                person.full_name
                                                                                            }
                                                                                        </p>
                                                                                        <p className="truncate text-xs text-muted-foreground">
                                                                                            {
                                                                                                person.code
                                                                                            }
                                                                                            {person.dni
                                                                                                ? ` · DNI ${person.dni}`
                                                                                                : ''}
                                                                                        </p>
                                                                                    </div>
                                                                                    {person.active ===
                                                                                        false && (
                                                                                        <Badge
                                                                                            variant="outline"
                                                                                            className="shrink-0 text-[10px]"
                                                                                        >
                                                                                            Inactivo
                                                                                        </Badge>
                                                                                    )}
                                                                                </div>
                                                                            </ComboboxItem>
                                                                        ),
                                                                    )}
                                                                    {normalizedTypedPickup.length >=
                                                                        2 &&
                                                                        !hasExactPickupMatch && (
                                                                            <ComboboxItem
                                                                                value={
                                                                                    normalizedTypedPickup
                                                                                }
                                                                            >
                                                                                <span className="text-xs text-muted-foreground">
                                                                                    Usar
                                                                                    nombre
                                                                                    manual:{' '}
                                                                                    <strong className="text-foreground">
                                                                                        {
                                                                                            normalizedTypedPickup
                                                                                        }
                                                                                    </strong>
                                                                                </span>
                                                                            </ComboboxItem>
                                                                        )}
                                                                    {pickupError && (
                                                                        <p
                                                                            role="alert"
                                                                            className="px-2 py-2 text-xs text-destructive"
                                                                        >
                                                                            {
                                                                                pickupError
                                                                            }
                                                                        </p>
                                                                    )}
                                                                    {pickupOptions.length ===
                                                                        0 &&
                                                                        !pickupError &&
                                                                        normalizedTypedPickup.length <
                                                                            2 && (
                                                                            <ComboboxEmpty>
                                                                                Escribe
                                                                                un
                                                                                nombre
                                                                                para
                                                                                buscar
                                                                                o
                                                                                ingresar
                                                                                manualmente.
                                                                            </ComboboxEmpty>
                                                                        )}
                                                                </>
                                                            )}
                                                        </ComboboxList>
                                                    </ComboboxContent>
                                                </Combobox>
                                                <p className="text-xs text-muted-foreground">
                                                    Puedes elegir cualquier
                                                    pensionista registrado o
                                                    escribir un nombre
                                                    manualmente.
                                                </p>
                                                <InputError
                                                    message={
                                                        errors.picked_up_by
                                                    }
                                                />
                                            </div>
                                        )}
                                    </div>

                                    <InputError message={errors.attendance} />
                                </div>

                                <SheetFooter className="border-t border-state-secondary-border bg-state-secondary/40 px-6 py-4">
                                    <div className="grid grid-cols-3 gap-2 pb-2 text-xs">
                                        <div>
                                            <span className="block text-muted-foreground">
                                                Consumo
                                            </span>
                                            <strong className="font-mono text-sm">
                                                {formatCents(
                                                    totalConsumptionCents,
                                                )}
                                            </strong>
                                        </div>
                                        <div>
                                            <span className="block text-muted-foreground">
                                                Abono tickets
                                            </span>
                                            <strong className="font-mono text-sm text-success">
                                                {formatCents(totalCreditCents)}
                                            </strong>
                                        </div>
                                        <div className="text-right">
                                            <span className="block text-muted-foreground">
                                                Saldo final
                                            </span>
                                            <BalanceAmount
                                                cents={projectedBalanceCents}
                                                className="text-sm"
                                            />
                                        </div>
                                    </div>
                                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setSheetOpen(false)}
                                        >
                                            Cancelar
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Confirmar atención
                                        </Button>
                                    </div>
                                </SheetFooter>
                            </form>
                        )}
                    </div>
                </SheetContent>
            </Sheet>
        </>
    );
}
