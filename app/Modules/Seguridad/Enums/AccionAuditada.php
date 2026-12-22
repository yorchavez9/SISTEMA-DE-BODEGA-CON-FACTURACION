<?php

namespace App\Modules\Seguridad\Enums;

enum AccionAuditada: string
{
    case SesionIniciada = 'sesion.iniciada';
    case SesionCerrada = 'sesion.cerrada';
    case SesionFallida = 'sesion.fallida';
    case UsuarioCreado = 'usuario.creado';
    case UsuarioActualizado = 'usuario.actualizado';
    case ContrasenaCambiada = 'usuario.contrasena';
    case RolCreado = 'rol.creado';
    case RolActualizado = 'rol.actualizado';
    case RolEliminado = 'rol.eliminado';
    case EmpresaCreada = 'empresa.creada';
    case EmpresaActualizada = 'empresa.actualizada';
    case EmpresaEliminada = 'empresa.eliminada';
    case CertificadoActualizado = 'empresa.certificado';
    case CredencialesSunatActualizadas = 'empresa.credenciales_sunat';
    case TributacionActualizada = 'tributacion.actualizada';
    case SucursalCreada = 'sucursal.creada';
    case SucursalActualizada = 'sucursal.actualizada';
    case SucursalEliminada = 'sucursal.eliminada';
    case SerieCreada = 'serie.creada';
    case SerieActualizada = 'serie.actualizada';
    case SerieEliminada = 'serie.eliminada';
    case MetodoPagoCreado = 'metodo_pago.creado';
    case MetodoPagoActualizado = 'metodo_pago.actualizado';
    case PreferenciasActualizadas = 'preferencias.actualizadas';
    case AparienciaActualizada = 'apariencia.actualizada';
    case ConexionActualizada = 'conexion.actualizada';
    case CredencialesReemplazadas = 'conexion.credenciales';
    case ProductoCreado = 'producto.creado';
    case ProductoActualizado = 'producto.actualizado';
    case CategoriaCreada = 'categoria.creada';
    case CategoriaActualizada = 'categoria.actualizada';
    case MarcaCreada = 'marca.creada';
    case MarcaActualizada = 'marca.actualizada';
    case ClienteCreado = 'cliente.creado';
    case ClienteActualizado = 'cliente.actualizado';
    case ProveedorCreado = 'proveedor.creado';
    case ProveedorActualizado = 'proveedor.actualizado';
    case CompraRegistrada = 'compra.registrada';
    case CompraAnulada = 'compra.anulada';
    case PagoProveedorRegistrado = 'pago_proveedor.registrado';
    case PagoProveedorAnulado = 'pago_proveedor.anulado';
    case CajaGuardada = 'caja.guardada';
    case CajaAbierta = 'caja.abierta';
    case CajaMovida = 'caja.movida';
    case CajaCerrada = 'caja.cerrada';
    case DescuentoAplicado = 'venta.descuento';
    case VentaDevuelta = 'venta.devuelta';
    case AbonoRegistrado = 'abono.registrado';
    case AbonoAnulado = 'abono.anulado';
    case DeudaAnteriorCargada = 'deuda_anterior.cargada';
    case DeudaAnteriorAnulada = 'deuda_anterior.anulada';
    case DatosImportados = 'datos.importados';
    case ConteoAbierto = 'conteo.abierto';
    case ConteoAplicado = 'conteo.aplicado';
    case ConteoCancelado = 'conteo.cancelado';
    case ComprobanteReintentado = 'comprobante.reintentado';
    case ComprobanteEnviado = 'comprobante.enviado';
    case ComprobanteAlCorreo = 'comprobante.correo';
    case CotizacionAnulada = 'cotizacion.anulada';
    case ResumenGenerado = 'resumen.generado';
    case SeriesSincronizadas = 'serie.sincronizada';
    case SeriesImportadas = 'serie.importada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SesionIniciada => 'Inicio de sesión',
            self::SesionCerrada => 'Cierre de sesión',
            self::SesionFallida => 'Intento de acceso fallido',
            self::UsuarioCreado => 'Usuario creado',
            self::UsuarioActualizado => 'Usuario actualizado',
            self::ContrasenaCambiada => 'Contraseña cambiada',
            self::RolCreado => 'Rol creado',
            self::RolActualizado => 'Rol actualizado',
            self::RolEliminado => 'Rol eliminado',
            self::EmpresaCreada => 'Empresa creada',
            self::EmpresaActualizada => 'Datos de la empresa actualizados',
            self::EmpresaEliminada => 'Empresa eliminada',
            self::CertificadoActualizado => 'Certificado digital reemplazado',
            self::CredencialesSunatActualizadas => 'Credenciales SOL actualizadas',
            self::TributacionActualizada => 'Régimen o IGV cambiado',
            self::SucursalCreada => 'Sucursal creada',
            self::SucursalActualizada => 'Sucursal actualizada',
            self::SucursalEliminada => 'Sucursal eliminada',
            self::SerieCreada => 'Serie creada',
            self::SerieActualizada => 'Serie actualizada',
            self::SerieEliminada => 'Serie eliminada',
            self::MetodoPagoCreado => 'Método de pago creado',
            self::MetodoPagoActualizado => 'Método de pago actualizado',
            self::PreferenciasActualizadas => 'Preferencias actualizadas',
            self::AparienciaActualizada => 'Apariencia actualizada',
            self::ConexionActualizada => 'Conexión guardada',
            self::CredencialesReemplazadas => 'Credenciales reemplazadas',
            self::ProductoCreado => 'Producto creado',
            self::ProductoActualizado => 'Producto actualizado',
            self::CategoriaCreada => 'Categoría creada',
            self::CategoriaActualizada => 'Categoría actualizada',
            self::MarcaCreada => 'Marca creada',
            self::MarcaActualizada => 'Marca actualizada',
            self::ClienteCreado => 'Cliente creado',
            self::ClienteActualizado => 'Cliente actualizado',
            self::ProveedorCreado => 'Proveedor creado',
            self::ProveedorActualizado => 'Proveedor actualizado',
            self::CompraRegistrada => 'Compra registrada',
            self::CompraAnulada => 'Compra anulada',
            self::PagoProveedorRegistrado => 'Pago a proveedor',
            self::PagoProveedorAnulado => 'Pago a proveedor anulado',
            self::CajaGuardada => 'Caja guardada',
            self::CajaAbierta => 'Caja abierta',
            self::CajaMovida => 'Ingreso o egreso de caja',
            self::CajaCerrada => 'Caja cerrada',
            self::DescuentoAplicado => 'Venta con descuento',
            self::VentaDevuelta => 'Devolución de venta',
            self::AbonoRegistrado => 'Abono de cliente',
            self::AbonoAnulado => 'Abono anulado',
            self::DeudaAnteriorCargada => 'Deuda anterior cargada',
            self::DeudaAnteriorAnulada => 'Deuda anterior anulada',
            self::DatosImportados => 'Datos importados desde Excel',
            self::ConteoAbierto => 'Conteo físico iniciado',
            self::ConteoAplicado => 'Conteo físico aplicado',
            self::ConteoCancelado => 'Conteo físico cancelado',
            self::ComprobanteReintentado => 'Comprobante corregido o reintentado',
            self::ComprobanteEnviado => 'Boleta enviada sin esperar el resumen',
            self::ComprobanteAlCorreo => 'Comprobante enviado al correo del cliente',
            self::CotizacionAnulada => 'Cotización anulada',
            self::ResumenGenerado => 'Resumen diario generado',
            self::SeriesSincronizadas => 'Series enviadas a la API',
            self::SeriesImportadas => 'Series traídas de la API',
        };
    }
}
