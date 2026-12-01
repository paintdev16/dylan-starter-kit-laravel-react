import { router, useForm } from '@inertiajs/react';
import { Check, Copy, KeyRound, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import {
    destroy as destroyToken,
    destroyAll as destroyAllTokens,
    store as storeToken,
} from '@/actions/App/Http/Controllers/Web/Settings/ApiTokenController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/dining';

export type ApiTokenItem = {
    id: number;
    name: string;
    last_used_at: string | null;
    expires_at: string | null;
    created_at: string | null;
};

export type NewApiToken = {
    name: string;
    token: string;
};

export default function ApiTokens({
    tokens,
    newToken,
}: {
    tokens: ApiTokenItem[];
    newToken?: NewApiToken | null;
}) {
    const [copied, setCopied] = useState(false);
    const form = useForm({ name: '' });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(storeToken.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    function copyToken(value: string) {
        void navigator.clipboard?.writeText(value);
        setCopied(true);
        window.setTimeout(() => setCopied(false), 2000);
    }

    function revoke(token: ApiTokenItem) {
        if (!window.confirm(`¿Revocar el token «${token.name}»?`)) {
            return;
        }
        router.delete(destroyToken.url(token.id), { preserveScroll: true });
    }

    function revokeAll() {
        if (
            !window.confirm(
                '¿Revocar todos los tokens API activos? Todas las sesiones de API se cerrarán.',
            )
        ) {
            return;
        }
        router.delete(destroyAllTokens.url(), { preserveScroll: true });
    }

    return (
        <section className="space-y-5 rounded-2xl border border-state-secondary-border bg-card p-4 text-card-foreground shadow-sm sm:space-y-6 sm:p-6 lg:p-8">
            <div className="flex flex-col gap-3.5 rounded-xl border border-state-primary-border bg-state-primary/50 p-3.5 sm:flex-row sm:items-center sm:justify-between sm:p-5">
                <div className="flex items-start gap-3.5">
                    <span className="flex size-9 shrink-0 items-center justify-center rounded-xl border border-state-primary-border bg-card text-primary shadow-xs sm:size-10">
                        <KeyRound
                            className="size-4 sm:size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="font-semibold text-foreground">
                                Tokens de acceso API (Sanctum)
                            </h2>
                            <Badge
                                variant="outline"
                                className="border-info-border bg-info-surface text-info"
                            >
                                {tokens.length}{' '}
                                {tokens.length === 1 ? 'activo' : 'activos'}
                            </Badge>
                        </div>
                        <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                            Crea o revoca tokens Bearer para consumir los
                            endpoints de la API desde aplicaciones externas.
                        </p>
                    </div>
                </div>
                {tokens.length > 0 && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={revokeAll}
                        className="w-full shrink-0 border-destructive/40 text-destructive hover:bg-destructive/10 sm:w-auto"
                    >
                        <Trash2 className="size-4" />
                        Revocar todos
                    </Button>
                )}
            </div>

            {newToken && (
                <div className="space-y-2 rounded-xl border border-success-border bg-success-surface p-4">
                    <p className="text-sm font-semibold text-success">
                        Token «{newToken.name}» generado. Cópialo ahora, no
                        volverá a mostrarse:
                    </p>
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <code className="flex-1 overflow-x-auto rounded-lg border border-success-border bg-card px-3 py-2 font-mono text-xs break-all text-foreground">
                            {newToken.token}
                        </code>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => copyToken(newToken.token)}
                            className="shrink-0 bg-card"
                        >
                            {copied ? (
                                <>
                                    <Check className="size-4" /> Copiado
                                </>
                            ) : (
                                <>
                                    <Copy className="size-4" /> Copiar
                                </>
                            )}
                        </Button>
                    </div>
                </div>
            )}

            <form
                onSubmit={submit}
                className="flex flex-col gap-3 sm:flex-row sm:items-end"
            >
                <div className="grid flex-1 gap-2">
                    <Label htmlFor="api-token-name">
                        Nombre del dispositivo o integración
                    </Label>
                    <Input
                        id="api-token-name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        placeholder="Ej. Tablet de caja, Postman, App móvil"
                        className="border-input bg-state-secondary/50 focus-visible:bg-card"
                        required
                    />
                    <InputError message={form.errors.name} />
                </div>
                <Button
                    type="submit"
                    disabled={form.processing}
                    className="w-full sm:w-auto"
                >
                    <Plus className="size-4" />
                    Generar token
                </Button>
            </form>

            {tokens.length === 0 ? (
                <p className="rounded-xl border border-dashed border-state-secondary-border bg-state-secondary/40 px-4 py-6 text-center text-sm text-muted-foreground">
                    No tienes tokens de acceso API activos.
                </p>
            ) : (
                <div className="divide-y divide-state-secondary-border overflow-hidden rounded-xl border border-state-secondary-border bg-state-secondary/30">
                    {tokens.map((token) => (
                        <div
                            key={token.id}
                            className="flex flex-wrap items-center justify-between gap-3 p-3.5 sm:px-4"
                        >
                            <div className="min-w-0 space-y-0.5">
                                <p className="text-sm font-semibold text-foreground">
                                    {token.name}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    Creado: {formatDateTime(token.created_at)} ·
                                    Último uso:{' '}
                                    {formatDateTime(token.last_used_at)}
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => revoke(token)}
                                className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                            >
                                <Trash2 className="size-4" />
                                Revocar
                            </Button>
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}
