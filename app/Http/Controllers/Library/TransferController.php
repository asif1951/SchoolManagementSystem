<?php

namespace App\Http\Controllers\Library;

use App\Models\Library\Book;
use App\Models\Library\Transfer;
use App\Services\Library\Inventory;
use App\Services\Library\LibraryException;
use App\Support\Lists;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/** Books moved between the two libraries: asked for by one person, approved by another. */
class TransferController extends LibraryController
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u->canDo('library.transfer') || $u->canDo('library.approve') || $u->canDo('library.school.view') || $u->canDo('library.business.view'), 403);
        $search = trim((string) $request->input('search'));
        $f = ['search' => $search, 'status' => in_array($request->input('status'), ['pending', 'approved', 'rejected'], true) ? (string) $request->input('status') : ''];

        $query = Transfer::query()->with(['book:id,title,code', 'requester:id,name', 'decider:id,name'])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('no', 'like', "{$search}%")->orWhereHas('book', fn ($b) => $b->where('title', 'like', "%{$search}%")->orWhere('code', 'like', "{$search}%"))))
            ->when($f['status'] !== '', fn ($q) => $q->where('status', $f['status']))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('id');

        return Inertia::render('Library/Transfers', [
            'filters' => $f, 'names' => Inventory::SCOPES,
            'rows' => Lists::page($query, 15)->through(fn (Transfer $t) => ['id' => $t->id, 'no' => $t->no, 'book' => $t->book?->title, 'code' => $t->book?->code, 'from' => $t->from_scope, 'to' => $t->to_scope, 'qty' => $t->qty, 'status' => $t->status, 'note' => $t->note, 'by' => $t->requester?->name, 'decided_by' => $t->decider?->name, 'at' => $t->created_at->format('Y-m-d H:i'), 'decided_at' => $t->decided_at?->format('Y-m-d H:i')]),
            'can' => ['request' => $u->canDo('library.transfer'), 'approve' => $u->canDo('library.approve')],
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canDo('library.transfer'), 403);
        $d = $request->validate(['book_id' => ['required', 'exists:lib_books,id'], 'from_scope' => ['required', 'in:school,business'], 'qty' => ['required', 'integer', 'min:1', 'max:1000000'], 'note' => ['nullable', 'string', 'max:200']]);
        $d['to_scope'] = $d['from_scope'] === 'school' ? 'business' : 'school';

        if (Inventory::qty((int) $d['book_id'], $d['from_scope']) < $d['qty']) {
            return back()->with('error', 'Not enough stock in the ' . strtolower(Inventory::SCOPES[$d['from_scope']]) . ' for this transfer.');
        }

        DB::transaction(function () use ($d, $request) {
            $t = Transfer::create($d + ['requested_by' => $request->user()->id]);
            Inventory::number($t, 'TRF');
        });

        return back()->with('success', 'Transfer asked for. It moves once someone with approval rights accepts it.');
    }

    public function decide(Request $request, Transfer $transfer, string $decision)
    {
        abort_unless($request->user()->canDo('library.approve'), 403);

        return $this->attempt(function () use ($request, $transfer, $decision) {
            DB::transaction(function () use ($request, $transfer, $decision) {
                $t = Transfer::whereKey($transfer->id)->lockForUpdate()->first();
                if ($t->status !== 'pending') {
                    throw new LibraryException('This transfer was already decided.');
                }
                if ($decision === 'approve') {
                    Inventory::move($t->book_id, $t->from_scope, 'transfer_out', -$t->qty, $t->no, 'To the ' . strtolower(Inventory::SCOPES[$t->to_scope]));
                    Inventory::move($t->book_id, $t->to_scope, 'transfer_in', $t->qty, $t->no, 'From the ' . strtolower(Inventory::SCOPES[$t->from_scope]));
                    Book::whereKey($t->book_id)->update([$t->to_scope === 'school' ? 'in_school' : 'in_business' => true]);
                }
                $t->update(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            });
        }, $decision === 'approve' ? 'Transfer approved; both stocks are updated.' : 'Transfer rejected.');
    }
}
