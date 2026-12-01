import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

export type PaginatedResponse<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        per_page: number;
        to: number | null;
        total: number;
    };
};

export default function DiningPagination({
    meta,
    links,
}: {
    meta: PaginatedResponse<unknown>['meta'];
    links: PaginatedResponse<unknown>['links'];
}) {
    if (meta.total === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-state-secondary-border bg-state-secondary/70 px-4 py-3 text-sm text-muted-foreground">
            <span>
                Mostrando {meta.from ?? 0}–{meta.to ?? 0} de {meta.total} ·
                Página {meta.current_page} de {meta.last_page}
            </span>
            <div className="flex gap-2">
                {links.prev ? (
                    <Button
                        variant="outline"
                        size="sm"
                        asChild
                        className="border-state-secondary-border bg-card hover:bg-state-primary"
                    >
                        <Link href={links.prev} preserveScroll>
                            Anterior
                        </Link>
                    </Button>
                ) : (
                    <Button
                        variant="outline"
                        size="sm"
                        disabled
                        className="border-state-secondary-border bg-card"
                    >
                        Anterior
                    </Button>
                )}
                {links.next ? (
                    <Button
                        variant="outline"
                        size="sm"
                        asChild
                        className="border-state-secondary-border bg-card hover:bg-state-primary"
                    >
                        <Link href={links.next} preserveScroll>
                            Siguiente
                        </Link>
                    </Button>
                ) : (
                    <Button
                        variant="outline"
                        size="sm"
                        disabled
                        className="border-state-secondary-border bg-card"
                    >
                        Siguiente
                    </Button>
                )}
            </div>
        </div>
    );
}
