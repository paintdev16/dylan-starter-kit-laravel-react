import { Head, router } from '@inertiajs/react';
import { Save, SlidersHorizontal } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { update as updateDiningSettings } from '@/actions/App/Http/Controllers/Web/Dining/DiningSettingsController';
import { DiningPageHeader } from '@/components/dining/page-header';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { centsToInput, formatCents, solesToCents } from '@/lib/dining';
import { edit as diningSettingsEdit } from '@/routes/dining/settings';

export default function DiningSettingsIndex({
    settings,
}: {
    settings: {
        ticket_value_cents: number;
        breakfast_price_cents: number;
        lunch_price_cents: number;
    };
}) {
    const [ticketValue, setTicketValue] = useState(
        centsToInput(settings.ticket_value_cents),
    );
    const [breakfastPrice, setBreakfastPrice] = useState(
        centsToInput(settings.breakfast_price_cents),
    );
    const [lunchPrice, setLunchPrice] = useState(
        centsToInput(settings.lunch_price_cents),
    );
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function submit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        router.patch(
            updateDiningSettings.url(),
            {
                ticket_value_cents: solesToCents(ticketValue),
                breakfast_price_cents: solesToCents(breakfastPrice),
                lunch_price_cents: solesToCents(lunchPrice),
            },
            {
                preserveScroll: true,
                onError: (err) => setErrors(err),
                onFinish: () => setProcessing(false),
            },
        );
    }

    return (
        <div className="mx-auto w-full max-w-4xl space-y-6 px-4 pt-8 pb-12 sm:px-6">
            <Head title="Tarifas del comedor" />

            <DiningPageHeader
                icon={SlidersHorizontal}
                eyebrow="Comedor · Configuración"
                title="Tarifas del comedor"
                description="Configura los precios vigentes en soles para tickets físicos, desayunos y almuerzos económicos."
            />

            <section className="rounded-2xl border border-state-secondary-border bg-card p-6 shadow-sm sm:p-8">
                <form onSubmit={submit} className="space-y-6">
                    <div className="grid gap-5 sm:grid-cols-3">
                        <div className="grid gap-2">
                            <Label htmlFor="ticket-value">
                                Valor del ticket (S/)
                            </Label>
                            <Input
                                id="ticket-value"
                                type="number"
                                step="0.01"
                                min="0.01"
                                value={ticketValue}
                                onChange={(event) =>
                                    setTicketValue(event.target.value)
                                }
                                required
                            />
                            <p className="text-xs text-muted-foreground">
                                Vista previa:{' '}
                                {formatCents(solesToCents(ticketValue))}
                            </p>
                            <InputError message={errors.ticket_value_cents} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="breakfast-price">
                                Desayuno económico (S/)
                            </Label>
                            <Input
                                id="breakfast-price"
                                type="number"
                                step="0.01"
                                min="0.01"
                                value={breakfastPrice}
                                onChange={(event) =>
                                    setBreakfastPrice(event.target.value)
                                }
                                required
                            />
                            <p className="text-xs text-muted-foreground">
                                Vista previa:{' '}
                                {formatCents(solesToCents(breakfastPrice))}
                            </p>
                            <InputError
                                message={errors.breakfast_price_cents}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="lunch-price">
                                Almuerzo económico (S/)
                            </Label>
                            <Input
                                id="lunch-price"
                                type="number"
                                step="0.01"
                                min="0.01"
                                value={lunchPrice}
                                onChange={(event) =>
                                    setLunchPrice(event.target.value)
                                }
                                required
                            />
                            <p className="text-xs text-muted-foreground">
                                Vista previa:{' '}
                                {formatCents(solesToCents(lunchPrice))}
                            </p>
                            <InputError message={errors.lunch_price_cents} />
                        </div>
                    </div>

                    <div className="flex justify-end border-t border-state-secondary-border pt-4">
                        <Button type="submit" disabled={processing}>
                            <Save className="size-4" />
                            Guardar tarifas
                        </Button>
                    </div>
                </form>
            </section>
        </div>
    );
}

DiningSettingsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Tarifas del comedor',
            href: diningSettingsEdit(),
        },
    ],
};
