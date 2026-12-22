/** Sin HTTPS el portapapeles moderno no existe: se usa el método clásico. */
export async function copiar(
    texto: string,
    campo?: HTMLTextAreaElement | HTMLInputElement | null,
): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(texto);

        return true;
    } catch {
        if (!campo) {
            const auxiliar = document.createElement('textarea');
            auxiliar.value = texto;
            auxiliar.setAttribute('readonly', '');
            auxiliar.style.position = 'fixed';
            auxiliar.style.opacity = '0';
            document.body.append(auxiliar);
            auxiliar.select();
            const hecho = document.execCommand('copy');
            auxiliar.remove();

            return hecho;
        }

        campo.select();

        return document.execCommand('copy');
    }
}
