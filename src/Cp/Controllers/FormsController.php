<?php

declare(strict_types=1);

namespace Crom\Cp\Controllers;

use Crom\Blueprints\Field;
use Crom\Contracts\FormRepository;
use Crom\Contracts\SubmissionRepository;
use Crom\Cp\Concerns\AuthorizesPermission;
use Crom\Forms\Form;
use Crom\Forms\Submission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lists, creates and configures forms; browses, exports and deletes their submissions.
 */
class FormsController
{
    use AuthorizesPermission;

    private const PER_PAGE = 25;

    /** Columns of the submissions table, besides the date. */
    private const LIST_COLUMNS = 3;

    public function __construct(
        private readonly FormRepository $forms,
        private readonly SubmissionRepository $submissions,
    ) {}

    public function index(): View
    {
        $this->authorize('forms');

        return view('crom::cp.forms.index', ['forms' => $this->forms->all()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('forms');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'handle' => ['nullable', 'string', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/'],
        ]);
        $handle = ($data['handle'] ?? null) ?: Str::snake(Str::slug($data['title'], '_'));

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $handle) || $this->forms->find($handle)) {
            return back()->withErrors(['handle' => __('A form with this handle already exists, or the handle is invalid.')])->withInput();
        }

        $this->forms->save(Form::make($handle, ['title' => $data['title']]));

        return redirect()->route('crom.forms.show', $handle)->with('crom.status', __('Form created.'));
    }

    public function show(Request $request, string $form): View
    {
        $this->authorize('forms');
        $model = $this->find($form);
        $page = max(1, (int) $request->query('page', 1));

        $submissions = $this->submissions->paginate($model->handle(), self::PER_PAGE, $page)
            ->withPath(route('crom.forms.show', $model->handle()));

        return view('crom::cp.forms.show', [
            'form' => $model,
            'columns' => $model->fields()->take(self::LIST_COLUMNS)->values(),
            'submissions' => $submissions,
            'notifications' => old('email', array_map(fn ($email) => [
                'to' => is_array($email['to'] ?? null) ? implode(', ', $email['to']) : (string) ($email['to'] ?? ''),
                'subject' => (string) ($email['subject'] ?? ''),
                'reply_to' => (string) ($email['reply_to'] ?? ''),
            ], array_values(array_filter((array) $model->get('email', []), 'is_array')))),
            'fieldChoices' => $model->fields()->mapWithKeys(fn (Field $field) => [$field->handle() => $field->display()])->all(),
        ]);
    }

    public function update(Request $request, string $form): RedirectResponse
    {
        $this->authorize('forms');
        $model = $this->find($form);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'store' => ['boolean'],
            'honeypot' => ['nullable', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/'],
            'success_message' => ['nullable', 'string', 'max:500'],
            'submit_label' => ['nullable', 'string', 'max:60'],
            'redirect' => ['nullable', 'string', 'max:500', 'regex:~^(/(?!/)|https?://)\S*$~i'],
            'email' => ['array', 'max:10'],
            'email.*.to' => ['required', 'string', 'max:500', function (string $attribute, mixed $value, \Closure $fail) {
                foreach (array_filter(array_map('trim', explode(',', (string) $value))) as $address) {
                    if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                        $fail(__(':address is not a valid email address.', ['address' => $address]));
                    }
                }
            }],
            'email.*.subject' => ['nullable', 'string', 'max:200'],
            'email.*.reply_to' => ['nullable', 'string', 'max:100'],
        ], [], [
            'email.*.to' => __('recipients'),
            'redirect' => __('redirect'),
        ]);

        $config = array_merge($model->config(), [
            'title' => $data['title'],
            'store' => $request->boolean('store'),
            'honeypot' => ($data['honeypot'] ?? null) ?: null,
            'success_message' => ($data['success_message'] ?? null) ?: null,
            'submit_label' => ($data['submit_label'] ?? null) ?: null,
            'redirect' => ($data['redirect'] ?? null) ?: null,
            'email' => array_values(array_map(fn (array $email) => array_filter([
                'to' => implode(', ', array_filter(array_map('trim', explode(',', (string) $email['to'])))),
                'subject' => trim((string) ($email['subject'] ?? '')),
                'reply_to' => trim((string) ($email['reply_to'] ?? '')),
            ], fn ($value) => $value !== ''), $data['email'] ?? [])),
        ]);

        $this->forms->save(Form::make($model->handle(), array_filter($config, fn ($value) => $value !== null && $value !== [])));

        return redirect()->route('crom.forms.show', $model->handle())->with('crom.status', __('Form saved.'));
    }

    public function destroy(string $form): RedirectResponse
    {
        $this->authorize('forms');
        $this->find($form)->delete();

        return redirect()->route('crom.forms.index')->with('crom.status', __('Form and submissions deleted.'));
    }

    public function export(string $form): StreamedResponse
    {
        $this->authorize('forms');
        $model = $this->find($form);
        $fields = $model->fields()->values();
        $submissions = $this->submissions->all($model->handle());

        return response()->streamDownload(function () use ($fields, $submissions) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['id', 'date', ...$fields->map(fn (Field $field) => $field->display())->all()], escape: '');

            foreach ($submissions as $submission) {
                fputcsv($out, [
                    $submission->id(),
                    $submission->date()->format('Y-m-d H:i:s'),
                    ...$fields->map(fn (Field $field) => self::csvSafe($submission->text($field->handle())))->all(),
                ], escape: '');
            }

            fclose($out);
        }, $model->handle().'-submissions-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function submission(string $form, string $submission): View
    {
        $this->authorize('forms');
        $model = $this->find($form);

        return view('crom::cp.forms.submission', [
            'form' => $model,
            'submission' => $this->findSubmission($model, $submission),
        ]);
    }

    public function destroySubmission(string $form, string $submission): RedirectResponse
    {
        $this->authorize('forms');
        $model = $this->find($form);
        $this->findSubmission($model, $submission)->delete();

        return redirect()->route('crom.forms.show', $model->handle())->with('crom.status', __('Submission deleted.'));
    }

    public function destroySubmissions(Request $request, string $form): RedirectResponse
    {
        $this->authorize('forms');
        $model = $this->find($form);
        $ids = array_values(array_filter((array) $request->input('ids', []), 'is_string'));
        $count = 0;

        foreach ($ids as $id) {
            $submission = $this->submissions->find($model->handle(), $id);
            if ($submission) {
                $submission->delete();
                $count++;
            }
        }

        return redirect()->route('crom.forms.show', $model->handle())
            ->with('crom.status', trans_choice('{1} :count submission deleted.|[2,*] :count submissions deleted.', $count, ['count' => $count]));
    }

    /**
     * Keep spreadsheet apps from running visitor input as a formula.
     */
    private static function csvSafe(string $value): string
    {
        return \Crom\Support\CsvSafe::cell($value);
    }

    private function find(string $handle): Form
    {
        return $this->forms->find($handle) ?? abort(404);
    }

    private function findSubmission(Form $form, string $id): Submission
    {
        return $this->submissions->find($form->handle(), $id) ?? abort(404);
    }
}
