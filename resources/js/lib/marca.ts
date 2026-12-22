/**
 * El nombre y el ícono del sistema se configuran en Configuración, Apariencia.
 * La primera página los trae en el HTML; al cambiarlos, se actualizan aquí sin
 * recargar.
 */
export function nombreDelSistema(): string {
    return (
        document
            .querySelector<HTMLMetaElement>('meta[name="application-name"]')
            ?.getAttribute('content') ??
        (import.meta.env.VITE_APP_NAME as string | undefined) ??
        ''
    );
}

const ORIGINALES: [string, Record<string, string>][] = [
    ['icon', { href: '/favicon.ico', sizes: 'any' }],
    ['icon', { href: '/favicon.svg', type: 'image/svg+xml' }],
    ['apple-touch-icon', { href: '/apple-touch-icon.png' }],
];

export function aplicarMarca(nombre: string, icono: string | null): void {
    const meta = document.querySelector('meta[name="application-name"]');

    if (meta && meta.getAttribute('content') !== nombre) {
        const anterior = meta.getAttribute('content') ?? '';
        meta.setAttribute('content', nombre);

        if (anterior && document.title.endsWith(anterior)) {
            document.title = document.title.slice(0, -anterior.length) + nombre;
        }
    }

    const enlaces: [string, Record<string, string>][] = icono
        ? [
              ['icon', { href: icono }],
              ['apple-touch-icon', { href: icono }],
          ]
        : ORIGINALES;
    const actuales = [
        ...document.head.querySelectorAll<HTMLLinkElement>('link[data-marca]'),
    ];

    if (
        actuales.length === enlaces.length &&
        actuales.every(
            (enlace, i) => enlace.getAttribute('href') === enlaces[i][1].href,
        )
    ) {
        return;
    }

    actuales.forEach((enlace) => enlace.remove());
    enlaces.forEach(([rel, atributos]) => {
        const enlace = document.createElement('link');
        enlace.rel = rel;
        enlace.dataset.marca = '';
        Object.entries(atributos).forEach(([clave, valor]) =>
            enlace.setAttribute(clave, valor),
        );
        document.head.appendChild(enlace);
    });
}
