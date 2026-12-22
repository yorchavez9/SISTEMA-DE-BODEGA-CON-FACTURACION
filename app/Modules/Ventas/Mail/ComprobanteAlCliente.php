<?php

namespace App\Modules\Ventas\Mail;

use App\Modules\Configuracion\Models\Empresa;
use App\Modules\Facturacion\Models\Comprobante;
use App\Modules\Facturacion\Services\EmisorElectronico;
use App\Modules\Facturacion\Services\RepresentacionImpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * El comprobante electrónico al correo del cliente, con su PDF y su XML. Va
 * por la cola: los archivos se piden a la API al enviarlo, no al cobrar.
 */
class ComprobanteAlCliente extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** La API puede tardar en responder: se reintenta con calma. */
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(public Comprobante $comprobante, public string $mensaje) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->comprobante->nombre()} · {$this->empresa()->nombre()}");
    }

    public function content(): Content
    {
        return new Content(view: 'mail.comprobante', with: [
            'empresa' => $this->empresa(),
            'comprobante' => $this->comprobante,
            'mensaje' => $this->mensaje,
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $numero = $this->comprobante->numero();
        $adjuntos = [
            Attachment::fromData(fn (): string => app(RepresentacionImpresa::class)->contenido($this->comprobante, 'a4'), "{$numero}.pdf")
                ->withMime('application/pdf'),
        ];

        if ($this->comprobante->tieneArchivo('xml')) {
            $ruta = app(EmisorElectronico::class)->archivo($this->comprobante, 'xml');
            $adjuntos[] = Attachment::fromData(fn (): string => (string) Storage::disk('local')->get($ruta), "{$numero}.xml")
                ->withMime('application/xml');
        }

        return $adjuntos;
    }

    private function empresa(): Empresa
    {
        return Empresa::query()->findOrFail($this->comprobante->empresa_id);
    }
}
