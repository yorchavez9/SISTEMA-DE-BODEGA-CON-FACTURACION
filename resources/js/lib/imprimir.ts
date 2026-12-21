/** Imprime una página sin salir de la actual. Ella misma abre el diálogo. */
export function imprimir(url: string): void {
    document.getElementById('impresion')?.remove();

    const marco = document.createElement('iframe');
    marco.id = 'impresion';
    marco.title = 'Impresión';
    marco.style.cssText =
        'position:fixed;width:0;height:0;border:0;visibility:hidden';
    marco.src = url;
    document.body.append(marco);
}
