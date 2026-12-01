import { Minus, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export function parsePortions(raw: string): number | null {
    const trimmed = raw.trim();
    if (trimmed === '' || !/^\d+$/.test(trimmed)) {
        return null;
    }

    return Number.parseInt(trimmed, 10);
}

export function QuantityStepper({
    value,
    onChange,
    invalid = false,
    compact = false,
    label = 'Cantidad',
}: {
    value: string;
    onChange: (nextValue: string) => void;
    invalid?: boolean;
    compact?: boolean;
    label?: string;
}) {
    const parsed = parsePortions(value);
    const sizeClass = compact ? 'size-8' : 'size-9';

    function step(delta: number) {
        const nextVal = Math.max(1, (parsed ?? 0) + delta);
        onChange(String(nextVal));
    }

    return (
        <div className="flex items-center gap-1.5">
            <Button
                type="button"
                variant="outline"
                size="icon"
                className={cn(sizeClass, 'shrink-0')}
                aria-label={`Disminuir ${label.toLowerCase()}`}
                disabled={(parsed ?? 0) <= 1}
                onClick={() => step(-1)}
            >
                <Minus className="size-3.5" />
            </Button>
            <Input
                type="text"
                inputMode="numeric"
                aria-label={label}
                aria-invalid={invalid}
                value={value}
                onChange={(event) => {
                    if (/^\d*$/.test(event.target.value)) {
                        onChange(event.target.value);
                    }
                }}
                className={cn(
                    compact ? 'h-8 w-14 px-2 text-sm' : 'h-9',
                    'text-center font-mono',
                    invalid &&
                        'border-destructive focus-visible:ring-destructive/40',
                )}
            />
            <Button
                type="button"
                variant="outline"
                size="icon"
                className={cn(sizeClass, 'shrink-0')}
                aria-label={`Aumentar ${label.toLowerCase()}`}
                onClick={() => step(1)}
            >
                <Plus className="size-3.5" />
            </Button>
        </div>
    );
}
