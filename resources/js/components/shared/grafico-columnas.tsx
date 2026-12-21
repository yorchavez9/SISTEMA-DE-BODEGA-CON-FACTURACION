import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';

export type Punto = { etiqueta: string; corta: string; valor: string };

type GraficoColumnasProps = {
    titulo: string;
    puntos: Punto[];
    formatear: (valor: string | number) => string;
};

/** Marcas redondas (1, 2 o 5 por una potencia de 10) que abarcan los datos. */
function marcas(minimo: number, maximo: number): number[] {
    const bruto = (maximo - minimo) / 3 || 1;
    const potencia = 10 ** Math.floor(Math.log10(bruto));
    const paso =
        potencia * ([1, 2, 5].find((n) => n * potencia >= bruto) ?? 10);
    const desde = Math.floor(minimo / paso);
    const hasta = Math.max(Math.ceil(maximo / paso), desde + 1);

    return Array.from({ length: hasta - desde + 1 }, (_, i) =>
        Number(((desde + i) * paso).toFixed(2)),
    );
}

const eje = new Intl.NumberFormat('es-PE', { maximumFractionDigits: 2 });

/** Una sola serie en el tiempo. Los mismos valores están en la tabla. */
export function GraficoColumnas({
    titulo,
    puntos,
    formatear,
}: GraficoColumnasProps) {
    const valores = puntos.map(({ valor }) => Number(valor));
    const lineas = marcas(Math.min(0, ...valores), Math.max(0, ...valores));
    const base = lineas[0];
    const alto = lineas[lineas.length - 1] - base;
    const altura = (valor: number) => ((valor - base) / alto) * 100;
    const cada = Math.ceil(puntos.length / 8);

    return (
        <figure className="rounded-xl border p-4">
            <figcaption className="mb-5 text-sm font-medium">
                {titulo}
            </figcaption>
            <div className="flex gap-3">
                <div className="relative h-44 shrink-0 text-right text-xs text-muted-foreground tabular-nums">
                    {/* Reserva el ancho de la marca más larga. */}
                    <span className="invisible">
                        {lineas
                            .map((linea) => eje.format(linea))
                            .reduce((a, b) => (b.length > a.length ? b : a))}
                    </span>
                    {lineas.map((linea) => (
                        <span
                            key={linea}
                            className="absolute right-0 translate-y-1/2"
                            style={{ bottom: `${altura(linea)}%` }}
                        >
                            {eje.format(linea)}
                        </span>
                    ))}
                </div>
                <div className="min-w-0 flex-1">
                    <div className="relative h-44">
                        {lineas.map((linea) => (
                            <div
                                key={linea}
                                className="absolute inset-x-0 border-t"
                                style={{ bottom: `${altura(linea)}%` }}
                            />
                        ))}
                        <TooltipProvider>
                            <div className="absolute inset-0 flex">
                                {puntos.map((punto, indice) => {
                                    const valor = valores[indice];

                                    return (
                                        <Tooltip key={punto.etiqueta}>
                                            <TooltipTrigger asChild>
                                                <button
                                                    type="button"
                                                    aria-label={`${punto.etiqueta}: ${formatear(valor)}`}
                                                    className="group relative h-full min-w-0 flex-1 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                                >
                                                    <span
                                                        className={`absolute inset-x-px mx-auto max-w-6 bg-primary transition-opacity group-hover:opacity-75 ${valor < 0 ? 'rounded-b' : 'rounded-t'}`}
                                                        style={{
                                                            bottom: `${altura(Math.min(0, valor))}%`,
                                                            height: `${(Math.abs(valor) / alto) * 100}%`,
                                                        }}
                                                    />
                                                </button>
                                            </TooltipTrigger>
                                            <TooltipContent>
                                                <span className="font-semibold">
                                                    {formatear(valor)}
                                                </span>{' '}
                                                · {punto.etiqueta}
                                            </TooltipContent>
                                        </Tooltip>
                                    );
                                })}
                            </div>
                        </TooltipProvider>
                    </div>
                    <div
                        aria-hidden
                        className="mt-2 flex h-4 text-xs text-muted-foreground"
                    >
                        {puntos.map((punto, indice) => (
                            <span
                                key={punto.etiqueta}
                                className="relative min-w-0 flex-1"
                            >
                                {indice % cada === 0 && (
                                    <span className="absolute left-1/2 -translate-x-1/2 whitespace-nowrap">
                                        {punto.corta}
                                    </span>
                                )}
                            </span>
                        ))}
                    </div>
                </div>
            </div>
        </figure>
    );
}
