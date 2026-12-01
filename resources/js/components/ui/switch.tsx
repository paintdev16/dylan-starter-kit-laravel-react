import { Switch as BaseSwitch } from '@base-ui/react';
import type * as React from 'react';
import { cn } from '@/lib/utils';

type SwitchProps = Omit<
    React.ComponentProps<typeof BaseSwitch.Root>,
    'className'
> & {
    className?: string;
};

export function Switch({ className, ...props }: SwitchProps) {
    return (
        <BaseSwitch.Root
            data-slot="switch"
            className={cn(
                'inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full border border-transparent bg-input p-0.5 transition-colors outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-50 data-checked:bg-primary',
                className,
            )}
            {...props}
        >
            <BaseSwitch.Thumb
                data-slot="switch-thumb"
                className="pointer-events-none block size-4 rounded-full bg-background shadow-xs transition-transform data-checked:translate-x-4"
            />
        </BaseSwitch.Root>
    );
}
