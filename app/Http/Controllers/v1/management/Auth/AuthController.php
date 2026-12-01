<?php

namespace App\Http\Controllers\v1\management\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Http\Requests\v1\Management\Auth\AuthRequest;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AuthController extends Controller
{
    /**
     * Ruta predeterminada a la que se redirige si el rol no especifica una.
     */
    private const string DEFAULT_HOMEPAGE = '/dashboard';

    /**
     * Autentica a un usuario activo mediante correo y contraseña e inicia sesión.
     * Valida credenciales junto con status_id, regenera la sesión y devuelve los datos
     * del usuario autenticado o un error 401 si las credenciales no son válidas.
     *
     * @param AuthRequest $request
     * @return JsonResponse
     */
    public function authenticate(AuthRequest $request): JsonResponse
    {
        if (Auth::attempt(['email' => $request->input('email'), 'password' => $request->input('password'), 'status_id' => 't'])) {
            $user = Auth::user();
            $request->session()->regenerate();
            $message = 'Authenticated successfully';

            return response()->json([
                'message' => $message,
                'user' => $this->userPayload($user),
            ], SymfonyResponse::HTTP_OK);
        }

        return response()->json([
            'message' => 'Invalid credentials or inactive user',
        ], SymfonyResponse::HTTP_UNAUTHORIZED);
    }

    /**
     * Cierra la sesión activa del usuario y regenera el token CSRF.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Logged out successfully'
        ], SymfonyResponse::HTTP_OK);
    }

    /**
     * Obtiene la información básica, roles y permisos del usuario autenticado.
     *
     * @return JsonResponse
     */
    public function user(): JsonResponse
    {
        $user = Auth::user();
        $data = $this->userPayload($user);
        return response()->json($data);
    }

    /**
     * Construye el payload estándar del usuario para respuestas de autenticación.
     * Incluye datos básicos, roles, permisos y la ruta de inicio resuelta según su rol.
     *
     * @param $user
     * @return array
     */
    private function userPayload($user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles->pluck('name'),
            'permissions' => $user->getAllPermissions()->pluck('id'),
            'homepage' => $this->resolveHomepage($user),
        ];
    }

    /**
     * Determina la ruta de inicio (homepage) correspondiente al usuario.
     * Si el usuario tiene varios roles, se usa el de menor id.
     * Si el rol no tiene homepage definido, se usa el valor por defecto.
     *
     * @param $user
     * @return string
     */
    private function resolveHomepage($user): string
    {
        $role = $user->roles->sortBy('id')->first();

        return $role?->homepage ?: self::DEFAULT_HOMEPAGE;
    }
}
