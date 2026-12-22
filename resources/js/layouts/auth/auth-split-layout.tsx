import { Link, usePage } from '@inertiajs/react';
import { Boxes, ReceiptText, Store } from 'lucide-react';
import { LogoMarca } from '@/components/app-logo';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const VENTAJAS = [
    {
        icono: Store,
        titulo: 'Todas tus sucursales',
        texto: 'Ventas, caja y stock de cada local, al momento.',
    },
    {
        icono: ReceiptText,
        titulo: 'Boletas y facturas',
        texto: 'Emitidas ante SUNAT al cobrar, con su PDF, XML y CDR.',
    },
    {
        icono: Boxes,
        titulo: 'Inventario en orden',
        texto: 'Kardex, vencimientos y conteos sin hojas sueltas.',
    },
];

/**
 * Acceso en dos columnas: la marca a la izquierda y el formulario a la
 * derecha. En pantallas chicas queda solo el formulario, con el logo arriba.
 */
export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;

    return (
        <div className="grid min-h-dvh bg-background lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <aside className="relative hidden flex-col justify-between overflow-hidden rounded-3xl bg-card p-10 lg:m-3 lg:flex xl:p-14">
                <Link
                    href={home()}
                    className="flex items-center gap-3 self-start rounded-xl text-lg font-semibold focus-visible:foco"
                >
                    <LogoMarca className="size-10 rounded-xl" icono="size-5" />
                    {name}
                </Link>

                <div className="max-w-md space-y-10">
                    <h2 className="text-4xl leading-tight font-bold tracking-tight text-balance xl:text-5xl">
                        Tu bodega, en orden y al día.
                    </h2>
                    <ul className="space-y-6">
                        {VENTAJAS.map(({ icono: Icono, titulo, texto }) => (
                            <li key={titulo} className="flex gap-4">
                                <span className="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-background">
                                    <Icono
                                        className="size-5 text-primary"
                                        aria-hidden="true"
                                    />
                                </span>
                                <div className="space-y-0.5">
                                    <p className="font-semibold">{titulo}</p>
                                    <p className="text-sm text-muted-foreground">
                                        {texto}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="text-sm text-muted-foreground">
                    © {new Date().getFullYear()} {name}
                </p>
            </aside>

            <main className="flex items-center justify-center px-6 py-10 sm:px-10">
                <div className="w-full max-w-sm space-y-8">
                    <div className="space-y-6">
                        <Link
                            href={home()}
                            className="flex items-center gap-3 rounded-xl font-semibold focus-visible:foco lg:hidden"
                        >
                            <LogoMarca
                                className="size-10 rounded-xl"
                                icono="size-5"
                            />
                            {name}
                        </Link>
                        <div className="space-y-2">
                            <h1 className="text-2xl font-bold tracking-tight">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-sm text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
