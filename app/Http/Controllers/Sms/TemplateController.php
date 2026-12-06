<?php

namespace App\Http\Controllers\Sms;

use App\Models\Sms\Category;
use App\Models\Sms\Message;
use App\Models\Sms\Rule;
use App\Models\Sms\Template;
use App\Services\Sms\Text;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as V;
use Inertia\Inertia;

/** SMS List: the reusable wording and the categories it is filed under. */
class TemplateController extends SmsController
{
    public function index(Request $request)
    {
        $this->allow($request, 'sms.view', 'sms.templates', 'sms.send');
        $tab = $request->input('tab') === 'categories' ? 'categories' : 'templates';
        $search = trim((string) $request->input('search'));
        $f = ['tab' => $tab, 'search' => $search, 'category' => (int) $request->input('category') ?: '', 'status' => in_array($request->input('status'), ['active', 'inactive'], true) ? (string) $request->input('status') : ''];

        $rows = $tab === 'categories'
            ? Lists::page(Category::query()->withCount('templates')->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))->when($f['status'] !== '', fn ($q) => $q->where('is_active', $f['status'] === 'active'))->orderBy('name'), 15)
                ->through(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'code' => $c->code, 'is_active' => $c->is_active, 'templates' => $c->templates_count])
            : Lists::page(Template::query()->with('category:id,name')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('body', 'like', "%{$search}%")))
                ->when($f['category'], fn ($q, $v) => $q->where('category_id', $v))
                ->when($f['status'] !== '', fn ($q) => $q->where('is_active', $f['status'] === 'active'))->orderBy('name'), 12)
                ->through(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'category_id' => $t->category_id, 'category' => $t->category?->name, 'body' => $t->body, 'is_active' => $t->is_active, 'segments' => Text::segments($t->body)[0]]);

        return Inertia::render('Sms/Templates', [
            'tab' => $tab, 'rows' => $rows, 'filters' => $f, 'variables' => Text::VARIABLES, 'can' => $this->can($request),
            'categories' => Category::orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(Request $request)
    {
        $this->allow($request, 'sms.templates');
        $t = Template::create($this->data($request, null) + ['created_by' => $request->user()->id]);

        return back()->with('success', "Template \"{$t->name}\" added.");
    }

    public function update(Request $request, Template $template)
    {
        $this->allow($request, 'sms.templates');
        $d = $this->data($request, $template);
        if (! $d['is_active'] && Rule::where('template_id', $template->id)->where('is_active', true)->exists()) {
            return back()->with('error', 'An automatic message uses this template, so it cannot be switched off. Choose another template for it first.');
        }
        $template->update($d);

        return back()->with('success', "Template \"{$template->name}\" saved.");
    }

    public function destroy(Request $request, Template $template)
    {
        $this->allow($request, 'sms.templates');
        if (Rule::where('template_id', $template->id)->exists()) {
            return back()->with('error', 'An automatic message uses this template, so it cannot be deleted.');
        }
        $template->delete();   // sent messages keep their own text

        return back()->with('success', 'Template deleted.');
    }

    public function storeCategory(Request $request)
    {
        $this->allow($request, 'sms.templates');
        $d = $request->validate(['name' => ['required', 'string', 'max:80', 'unique:sms_categories,name']]);
        $c = Category::create($d + ['code' => $this->code($d['name']), 'is_active' => true]);

        return back()->with('success', "Category \"{$c->name}\" added.");
    }

    public function updateCategory(Request $request, Category $category)
    {
        $this->allow($request, 'sms.templates');
        $d = $request->validate(['name' => ['required', 'string', 'max:80', V::unique('sms_categories', 'name')->ignore($category->id)], 'is_active' => ['required', 'boolean']]);
        $category->update($d);

        return back()->with('success', "Category \"{$category->name}\" saved.");
    }

    public function destroyCategory(Request $request, Category $category)
    {
        $this->allow($request, 'sms.templates');
        if (Template::where('category_id', $category->id)->exists() || Message::where('category_id', $category->id)->exists() || Rule::where('category_id', $category->id)->exists()) {
            return back()->with('error', "\"{$category->name}\" is in use, so it cannot be deleted. Switch it off instead.");
        }
        $category->delete();

        return back()->with('success', 'Category deleted.');
    }

    private function data(Request $request, ?Template $t): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:100', V::unique('sms_templates', 'name')->ignore($t?->id)],
            'category_id' => ['nullable', 'exists:sms_categories,id'], 'body' => ['required', 'string', 'max:1000'], 'is_active' => ['required', 'boolean'],
        ]);
        if ($bad = Text::unknown($d['body'])) {
            abort(back()->withErrors(['body' => 'Unknown detail: {' . implode('}, {', $bad) . '}. Use the buttons to put a detail in.']));
        }

        return $d;
    }

    private function code(string $name): string
    {
        $base = \Illuminate\Support\Str::slug($name, '_') ?: 'category';
        $code = $base;
        for ($i = 2; Category::where('code', $code)->exists(); $i++) {
            $code = $base . '_' . $i;
        }

        return mb_substr($code, 0, 30);
    }
}
