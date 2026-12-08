<?php

namespace App\Providers;

use App\Events\PedidoPagado;
use App\Listeners\CrearEnvioInicial;
use App\Listeners\EnviarCorreoConfirmacion;
use App\Listeners\RegistrarSalidaDefinitivaInventario;
use App\Models\Carrito;
use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(PedidoPagado::class, RegistrarSalidaDefinitivaInventario::class);
        Event::listen(PedidoPagado::class, CrearEnvioInicial::class);
        Event::listen(PedidoPagado::class, EnviarCorreoConfirmacion::class);

        // ---------------------------------------------------------------------
        // Definición de Gates para los 5 Roles del Sistema y Reglas de Negocio
        // ---------------------------------------------------------------------

        // El Administrador tiene bypass implícito sobre cualquier autorización
        Gate::before(function (Usuario $user, string $ability): ?bool {
            if ($user->esAdmin()) {
                return true;
            }

            return null;
        });

        // Gates de Rol Base
        Gate::define('administrador', fn (Usuario $user): bool => $user->esAdmin());
        Gate::define('gerente', fn (Usuario $user): bool => $user->esGerente());
        Gate::define('ventas', fn (Usuario $user): bool => $user->esVentas());
        Gate::define('almacen', fn (Usuario $user): bool => $user->esAlmacen());
        Gate::define('compras', fn (Usuario $user): bool => $user->esCompras());
        Gate::define('cliente', fn (Usuario $user): bool => $user->esCliente());

        // Gates de Dominios Operativos
        Gate::define('gestionar-usuarios', fn (Usuario $user): bool => $user->esAdmin() || $user->esGerente());
        Gate::define('gestionar-sucursales', fn (Usuario $user): bool => $user->esAdmin());
        Gate::define('gestionar-ventas', fn (Usuario $user): bool => $user->esVentas() || $user->esGerente());
        Gate::define('gestionar-almacen', fn (Usuario $user): bool => $user->esAlmacen() || $user->esEncargado() || $user->esGerente());
        Gate::define('gestionar-compras', fn (Usuario $user): bool => $user->esCompras() || $user->esGerente());
        Gate::define('gestionar-productos', fn (Usuario $user): bool => $user->esAdmin() || $user->esGerente() || $user->esAlmacen() || $user->esEncargado() || $user->esCompras());
        Gate::define('dar-alta-productos', fn (Usuario $user): bool => $user->esAdmin() || $user->esGerente() || $user->esAlmacen() || $user->esEncargado() || $user->esCompras());
        Gate::define('dar-baja-productos', fn (Usuario $user): bool => $user->esAdmin() || $user->esGerente() || $user->esAlmacen() || $user->esEncargado() || $user->esCompras());

        // Gates de navegación del panel administrativo (sidebar)
        Gate::define('ver-dashboard-general', fn (Usuario $user): bool => $user->esAdmin());
        Gate::define('ver-reportes', fn (Usuario $user): bool => $user->esAdmin());
        Gate::define('ver-inventario', fn (Usuario $user): bool => $user->esAdmin() || $user->esGerente() || $user->esAlmacen() || $user->esEncargado() || $user->esCompras());

        // Aislamiento de Datos de Cliente (Seguridad y Privacidad Estricta)
        Gate::define('ver-pedido-propio', function (Usuario $user, Pedido $pedido): bool {
            return $user->cliente !== null && (int) $pedido->cliente_id === (int) $user->cliente->id;
        });

        Gate::define('gestionar-carrito-propio', function (Usuario $user, Carrito $carrito): bool {
            return $user->cliente !== null && (int) $carrito->cliente_id === (int) $user->cliente->id;
        });

        // ---------------------------------------------------------------------
        // Personalización de la Notificación Nativa de Restablecimiento de Contraseña en Español
        // ---------------------------------------------------------------------
        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            return route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);
        });

        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $email = method_exists($notifiable, 'getEmailForPasswordReset')
                ? $notifiable->getEmailForPasswordReset()
                : ($notifiable->email ?? '');

            $resetUrl = route('password.reset', [
                'token' => $token,
                'email' => $email,
            ]);

            $usuarioModel = $notifiable instanceof Usuario
                ? $notifiable
                : new Usuario([
                    'nombre' => $notifiable->nombre ?? $notifiable->name ?? 'Cliente ARCHIVUM',
                    'email' => $email,
                ]);

            return (new MailMessage)
                ->subject('ARCHIVUM · Restablecer tu Contraseña')
                ->view('emails.recuperacion-contrasena', [
                    'usuario' => $usuarioModel,
                    'token' => $token,
                    'resetUrl' => $resetUrl,
                ]);
        });
    }
}
