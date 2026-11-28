<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Addon\AddonManager;
use Crom\Addon\AddonSettingsRepository;
use Crom\Addon\AddonState;
use Crom\Blueprints\BlueprintSchema;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Fieldtypes\FieldtypeRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * CP Tools → Add-ons.
 */
class AddonsController
{
    use AuthorizesPermission;

    public function __construct(
        private readonly AddonManager $addons,
        private readonly AddonSettingsRepository $settings,
        private readonly AddonState $state,
        private readonly BlueprintSchema $schema,
        private readonly FieldtypeRegistry $fieldtypes,
    ) {}

    public function index(): View
    {
        $this->authorize('addons.view');

        return view('crom::cp.addons.index', [
            'title' => __('Add-ons'),
            'addons' => array_map(fn ($a) => $a->toArray(), $this->addons->all()),
            'canEdit' => auth('crom')->user()?->can('addons.edit') ?? false,
        ]);
    }

    public function edit(string $addon): View
    {
        $this->authorize('addons.edit');
        $model = $this->addons->find($addon) ?? abort(404);

        $blueprint = $this->addons->provider($addon)?->settingsBlueprintArray();
        if ($blueprint === null && $model->settingsBlueprint()) {
            $path = $model->path.'/'.$model->settingsBlueprint();
            $blueprint = is_file($path) ? \Crom\Support\Yaml::parseFile($path) : null;
        }

        $fields = $this->flattenFields(is_array($blueprint) ? $blueprint : []);
        $values = $this->settings->get($addon);
        $envStatus = [];
        foreach ($fields as $field) {
            if (($field['type'] ?? '') === 'env') {
                $envKey = (string) ($values[$field['handle']]['env'] ?? $field['env'] ?? '');
                $envStatus[$field['handle']] = [
                    'env' => $envKey,
                    'set' => $envKey !== '' && $this->settings->envIsSet($envKey),
                ];
            }
        }

        return view('crom::cp.addons.edit', [
            'title' => $model->name,
            'addon' => $model->toArray(),
            'fields' => $fields,
            'values' => $values,
            'envStatus' => $envStatus,
        ]);
    }

    public function update(Request $request, string $addon): RedirectResponse
    {
        $this->authorize('addons.edit');
        $model = $this->addons->find($addon) ?? abort(404);

        $blueprint = $this->addons->provider($addon)?->settingsBlueprintArray();
        if ($blueprint === null && $model->settingsBlueprint()) {
            $path = $model->path.'/'.$model->settingsBlueprint();
            $blueprint = is_file($path) ? \Crom\Support\Yaml::parseFile($path) : null;
        }

        $fields = $this->flattenFields(is_array($blueprint) ? $blueprint : []);
        $current = $this->settings->get($addon);
        $data = [];

        foreach ($fields as $field) {
            $handle = $field['handle'];
            if (($field['type'] ?? '') === 'env') {
                $envKey = (string) $request->input($handle.'_env', $field['env'] ?? $current[$handle]['env'] ?? '');
                $data[$handle] = ['env' => $envKey];
                continue;
            }

            $type = (string) ($field['type'] ?? 'text');
            if ($type === 'toggle') {
                $data[$handle] = $request->boolean($handle);
            } else {
                $data[$handle] = $request->input($handle);
            }
        }

        $this->settings->put($addon, $data);

        return redirect()->route('crom.addons.edit', $addon)->with('crom.status', __('Add-on settings saved.'));
    }

    public function enable(string $addon): RedirectResponse
    {
        $this->authorize('addons.edit');
        $this->addons->find($addon) ?? abort(404);
        $this->state->setEnabled($addon, true);

        return back()->with('crom.status', __('Add-on enabled. It will boot on the next request.'));
    }

    public function disable(string $addon): RedirectResponse
    {
        $this->authorize('addons.edit');
        $this->addons->find($addon) ?? abort(404);
        $this->state->setEnabled($addon, false);

        return back()->with('crom.status', __('Add-on disabled. It will not boot on the next request.'));
    }

    /**
     * @return list<array{handle: string, type: string, display: string, instructions?: string, env?: string}>
     */
    private function flattenFields(array $blueprint): array
    {
        $out = [];
        $sections = $blueprint['tabs'] ?? [['fields' => $blueprint['fields'] ?? []]];
        foreach ($sections as $tab) {
            foreach ((array) ($tab['fields'] ?? []) as $row) {
                if (isset($row['import'])) {
                    continue;
                }
                $handle = (string) ($row['handle'] ?? '');
                $field = (array) ($row['field'] ?? $row);
                if ($handle === '') {
                    continue;
                }
                $out[] = [
                    'handle' => $handle,
                    'type' => (string) ($field['type'] ?? 'text'),
                    'display' => (string) ($field['display'] ?? \Illuminate\Support\Str::headline($handle)),
                    'instructions' => (string) ($field['instructions'] ?? ''),
                    'env' => (string) ($field['env'] ?? ''),
                ];
            }
        }

        return $out;
    }
}
