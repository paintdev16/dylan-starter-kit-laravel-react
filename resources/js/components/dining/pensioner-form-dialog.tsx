import { router } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import {
    store as storePensioner,
    update as updatePensioner,
} from '@/actions/App/Http/Controllers/Web/Dining/PensionerController';
import InputError from '@/components/input-error';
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

export type EditablePensioner = {
    id: number;
    code: string;
    full_name: string;
    dni: string | null;
    phone: string | null;
    user_id: number | null;
};

export type LinkableUserOption = {
    id: number;
    name: string;
    email: string;
    linked: boolean;
};

export function PensionerFormDialog({
    open,
    onOpenChange,
    pensioner,
    users,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    pensioner: EditablePensioner | null;
    users: LinkableUserOption[];
}) {
    const [fullName, setFullName] = useState('');
    const [dni, setDni] = useState('');
    const [phone, setPhone] = useState('');
    const [userId, setUserId] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        if (!open) {
            return;
        }
        setFullName(pensioner?.full_name ?? '');
        setDni(pensioner?.dni ?? '');
        setPhone(pensioner?.phone ?? '');
        setUserId(pensioner?.user_id ? String(pensioner.user_id) : '');
        setErrors({});
    }, [open, pensioner]);

    const selectableUsers = users.filter(
        (u) => !u.linked || (pensioner !== null && pensioner.user_id === u.id),
    );

    function submit(event: FormEvent) {
        event.preventDefault();
        setProcessing(true);
        setErrors({});

        const payload = {
            full_name: fullName.trim(),
            dni: dni.trim() === '' ? null : dni.trim(),
            phone: phone.trim() === '' ? null : phone.trim(),
            user_id: userId === '' ? null : Number(userId),
        };

        const options = {
            preserveScroll: true,
            onError: (err: Record<string, string>) => setErrors(err),
            onSuccess: () => onOpenChange(false),
            onFinish: () => setProcessing(false),
        };

        if (pensioner) {
            router.patch(updatePensioner.url(pensioner.id), payload, options);
        } else {
            router.post(storePensioner.url(), payload, options);
        }
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {pensioner ? 'Editar ficha' : 'Nuevo pensionista'}
                    </DialogTitle>
                    <DialogDescription>
                        Completa los datos identificativos de la ficha del
                        pensionista.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="pensioner-name">Nombre completo</Label>
                        <Input
                            id="pensioner-name"
                            value={fullName}
                            onChange={(event) =>
                                setFullName(event.target.value)
                            }
                            required
                        />
                        <InputError message={errors.full_name} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="pensioner-dni">
                                DNI (8 dígitos, opcional)
                            </Label>
                            <Input
                                id="pensioner-dni"
                                value={dni}
                                maxLength={8}
                                onChange={(event) => setDni(event.target.value)}
                                placeholder="12345678"
                            />
                            <InputError message={errors.dni} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="pensioner-phone">
                                Teléfono (opcional)
                            </Label>
                            <Input
                                id="pensioner-phone"
                                value={phone}
                                maxLength={15}
                                onChange={(event) =>
                                    setPhone(event.target.value)
                                }
                                placeholder="987654321"
                            />
                            <InputError message={errors.phone} />
                        </div>
                    </div>

                    {selectableUsers.length > 0 && (
                        <div className="grid gap-2">
                            <Label htmlFor="pensioner-user">
                                Vincular cuenta de usuario (opcional)
                            </Label>
                            <Select
                                value={userId || 'none'}
                                onValueChange={(value) =>
                                    setUserId(value === 'none' ? '' : value)
                                }
                            >
                                <SelectTrigger id="pensioner-user">
                                    <SelectValue placeholder="Sin usuario vinculado" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        Sin usuario vinculado
                                    </SelectItem>
                                    {selectableUsers.map((userOption) => (
                                        <SelectItem
                                            key={userOption.id}
                                            value={String(userOption.id)}
                                        >
                                            {userOption.name} (
                                            {userOption.email})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.user_id} />
                        </div>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {pensioner ? 'Guardar cambios' : 'Registrar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
