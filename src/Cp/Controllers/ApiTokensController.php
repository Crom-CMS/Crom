<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Contracts\ApiTokenRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Create and revoke REST API tokens (Users → API tokens).
 */
class ApiTokensController
{
    use AuthorizesPermission;

    public function __construct(private readonly ApiTokenRepository $tokens) {}

    public function index(): View
    {
        $this->authorize('users');

        return view('crom::cp.api-tokens.index', [
            'tokens' => $this->tokens->all(),
            'plain' => session('crom.api_token_plain'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('users');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'abilities' => ['nullable', 'array'],
            'abilities.*' => ['string', 'max:60'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $abilities = array_values(array_filter((array) ($data['abilities'] ?? []), fn ($a) => is_string($a) && $a !== ''));
        if ($abilities === []) {
            $abilities = ['read'];
        }

        $user = Auth::guard('crom')->user();
        [$token, $plain] = $this->tokens->create(
            $data['name'],
            $user?->id(),
            $abilities,
            isset($data['expires_at']) ? Carbon::parse($data['expires_at']) : null,
        );

        return redirect()
            ->route('crom.api-tokens.index')
            ->with('crom.status', __('API token created.'))
            ->with('crom.api_token_plain', $plain)
            ->with('crom.api_token_id', $token->id());
    }

    public function destroy(string $token): RedirectResponse
    {
        $this->authorize('users');
        $model = $this->tokens->find($token) ?? abort(404);
        $this->tokens->delete($model);

        return redirect()->route('crom.api-tokens.index')->with('crom.status', __('API token revoked.'));
    }
}
