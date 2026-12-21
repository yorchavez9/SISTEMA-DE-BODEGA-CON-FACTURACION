import { Search } from 'lucide-react';
import { useState } from 'react';
import type { SubmitEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type BusquedaProps = {
    valor: string;
    etiqueta: string;
    onBuscar: (texto: string) => void;
};

export function Busqueda({ valor, etiqueta, onBuscar }: BusquedaProps) {
    const [texto, setTexto] = useState(valor);

    const enviar = (evento: SubmitEvent) => {
        evento.preventDefault();
        onBuscar(texto);
    };

    return (
        <form onSubmit={enviar} className="flex w-full max-w-md gap-2">
            <Input
                type="search"
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                placeholder={etiqueta}
                aria-label={etiqueta}
            />
            <Button type="submit" variant="outline">
                <Search /> Buscar
            </Button>
        </form>
    );
}
