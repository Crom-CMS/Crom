<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Seo\NotFoundLog;
use Crom\Seo\Redirect;
use Crom\Seo\RedirectRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

class RedirectsController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly RedirectRepository $redirects,
        private readonly NotFoundLog $notFound,
    ) {}

    public function index(): View
    {
        $this->authorize('seo');

        return view('crom::cp.redirects.index', [
            'redirects' => $this->redirects->all(),
            'notFound' => $this->notFound->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('seo');
        $data = $request->validate([
            'from' => ['required', 'string', 'max:500'],
            'to' => ['required', 'string', 'max:1000'],
            'status' => ['nullable', 'in:301,302'],
        ]);

        $redirect = Redirect::fromArray([
            'from' => $data['from'],
            'to' => $data['to'],
            'status' => (int) ($data['status'] ?? 301),
            'enabled' => true,
        ]);

        if (! $redirect) {
            throw ValidationException::withMessages(['from' => __('Enter a valid path starting with /.')]);
        }

        $this->redirects->put($redirect);
        $this->notFound->forget($redirect->from);

        return redirect()->route('crom.redirects.index')->with('crom.status', __('Redirect saved.'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->authorize('seo');
        $from = (string) $request->input('from');
        $this->redirects->delete($from);

        return redirect()->route('crom.redirects.index')->with('crom.status', __('Redirect deleted.'));
    }

    public function clearLog(): RedirectResponse
    {
        $this->authorize('seo');
        $this->notFound->clear();

        return redirect()->route('crom.redirects.index')->with('crom.status', __('404 log cleared.'));
    }

    public function promote(Request $request): RedirectResponse
    {
        $this->authorize('seo');
        $data = $request->validate([
            'from' => ['required', 'string'],
            'to' => ['required', 'string', 'max:1000'],
        ]);

        $redirect = Redirect::fromArray(['from' => $data['from'], 'to' => $data['to'], 'status' => 301]);
        if (! $redirect) {
            throw ValidationException::withMessages(['from' => __('Invalid path.')]);
        }

        $this->redirects->put($redirect);
        $this->notFound->forget($redirect->from);

        return redirect()->route('crom.redirects.index')->with('crom.status', __('Redirect created from 404.'));
    }
}
