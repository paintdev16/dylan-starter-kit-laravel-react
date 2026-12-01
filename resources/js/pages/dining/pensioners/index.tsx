import { Head, router, usePage } from '@inertiajs/react';
import { Plus, Search, Users } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DiningPageHeader } from '@/components/dining/page-header';
import { PensionerActionButtons } from '@/components/dining/pensioner-actions';
import {
    PensionerFormDialog,
    type LinkableUserOption,
} from '@/components/dining/pensioner-form-dialog';
import {
    BalanceAmount,
    FingerprintStatusBadge,
    PensionerStatusBadge,
} from '@/components/dining/status-badges';
import DiningPagination, {
    type PaginatedResponse,
} from '@/components/dining-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
import { index as pensionersIndex } from '@/routes/dining/pensioners';

export type PensionerItem = {
    id: number;
    code: string;
    full_name: string;
    dni: string | null;
    phone: string | null;
    user_id: number | null;
    active: boolean;
    fingerprint_enrolled?: boolean;
    temporary_profile: boolean;
    balance_cents: number;
    tickets_balance: number;
};

export default function PensionersIndex({
    pensioners,
    filters,
    users,
    searchOnly,
    canFilterByFingerprint,
}: {
    pensioners: PaginatedResponse<PensionerItem>;
    filters: { q: string; filter: string };
    users: LinkableUserOption[];
    searchOnly: boolean;
    canFilterByFingerprint: boolean;
}) {
    const { auth } = usePage().props;
    const dining = auth.dining;
    const [search, setSearch] = useState(filters.q);
    const [filter, setFilter] = useState(filters.filter);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<PensionerItem | null>(null);

    function applyFilters(nextFilter = filter, nextSearch = search) {
        const query: Record<string, string> = {};
        if (nextSearch.trim() !== '') {
            query.q = nextSearch.trim();
        }
        if (nextFilter !== 'all') {
            query.filter = nextFilter;
        }
        router.get(pensionersIndex.url({ query }), {}, { preserveState: true });
    }

    function handleSearchSubmit(event: FormEvent) {
        event.preventDefault();
        applyFilters(filter, search);
    }

    function openForm(item: PensionerItem | null = null) {
        setEditing(item);
        setDialogOpen(true);
    }

    return (
        <div className="mx-auto w-full max-w-6xl space-y-6 px-4 pt-8 pb-12 sm:px-6">
            <Head title="Pensionistas" />

            <DiningPageHeader
                icon={Users}
                eyebrow="Comedor · Padrón"
                title="Pensionistas"
                description="Consulta el padrón, gestiona fichas, estado de actividad, enrolamiento biométrico y saldos."
                badges={
                    <Badge
                        variant="outline"
                        className="border-info-border bg-info-surface text-info"
                    >
                        {pensioners.meta.total}{' '}
                        {pensioners.meta.total === 1 ? 'ficha' : 'fichas'}
                    </Badge>
                }
                actions={
                    dining.canCreatePensioners && (
                        <Button onClick={() => openForm()}>
                            <Plus className="size-4" />
                            Nuevo pensionista
                        </Button>
                    )
                }
            />

            <section className="space-y-4 rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm sm:p-8">
                <form
                    onSubmit={handleSearchSubmit}
                    className="flex flex-wrap items-center gap-3"
                >
                    <div className="relative min-w-60 flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Buscar por nombre, DNI o teléfono..."
                            className="pl-9"
                        />
                    </div>
                    <Select
                        value={filter}
                        onValueChange={(value) => {
                            setFilter(value);
                            applyFilters(value, search);
                        }}
                    >
                        <SelectTrigger className="w-44">
                            <SelectValue placeholder="Filtrar estado" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos</SelectItem>
                            <SelectItem value="active">Activos</SelectItem>
                            <SelectItem value="inactive">Inactivos</SelectItem>
                            {canFilterByFingerprint && (
                                <SelectItem value="enrolled">
                                    Con huella
                                </SelectItem>
                            )}
                        </SelectContent>
                    </Select>
                    <Button type="submit" variant="outline">
                        Buscar
                    </Button>
                </form>

                {searchOnly && filters.q === '' ? (
                    <div className="rounded-xl border border-dashed border-state-primary-border bg-state-secondary/40 p-10 text-center text-sm text-muted-foreground">
                        Ingresa un nombre, DNI o teléfono para buscar
                        pensionistas.
                    </div>
                ) : (
                    <>
                        <div className="overflow-hidden rounded-xl border border-state-secondary-border">
                            <Table>
                                <TableHeader className="bg-state-secondary">
                                    <TableRow>
                                        <TableHead>Pensionista</TableHead>
                                        <TableHead>DNI / Teléfono</TableHead>
                                        <TableHead>Estado</TableHead>
                                        <TableHead className="text-right">
                                            Saldo
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Acciones
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {pensioners.data.length === 0 ? (
                                        <TableRow>
                                            <TableCell
                                                colSpan={5}
                                                className="h-28 text-center text-muted-foreground"
                                            >
                                                No se encontraron pensionistas.
                                            </TableCell>
                                        </TableRow>
                                    ) : (
                                        pensioners.data.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell className="font-medium text-foreground">
                                                    {item.full_name}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    <div>
                                                        DNI: {item.dni ?? '—'}
                                                    </div>
                                                    <div>
                                                        Tel: {item.phone ?? '—'}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex flex-wrap gap-1.5">
                                                        <PensionerStatusBadge
                                                            active={item.active}
                                                        />
                                                        {item.fingerprint_enrolled !==
                                                            undefined && (
                                                            <FingerprintStatusBadge
                                                                enrolled={
                                                                    item.fingerprint_enrolled
                                                                }
                                                            />
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right text-sm">
                                                    <BalanceAmount
                                                        cents={
                                                            item.balance_cents
                                                        }
                                                    />
                                                    <div className="font-mono text-[11px] text-muted-foreground">
                                                        {item.tickets_balance}{' '}
                                                        tickets
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <PensionerActionButtons
                                                        pensioner={item}
                                                        canUpdate={
                                                            dining.canUpdatePensioners
                                                        }
                                                        canEnrollBiometrics={
                                                            dining.canEnrollBiometrics
                                                        }
                                                        onEdit={() =>
                                                            openForm(item)
                                                        }
                                                        showViewLink
                                                    />
                                                </TableCell>
                                            </TableRow>
                                        ))
                                    )}
                                </TableBody>
                            </Table>
                        </div>

                        <DiningPagination
                            meta={pensioners.meta}
                            links={pensioners.links}
                        />
                    </>
                )}
            </section>

            <PensionerFormDialog
                open={dialogOpen}
                onOpenChange={setDialogOpen}
                pensioner={editing}
                users={users}
            />
        </div>
    );
}

PensionersIndex.layout = {
    breadcrumbs: [
        {
            title: 'Pensionistas',
            href: pensionersIndex(),
        },
    ],
};
