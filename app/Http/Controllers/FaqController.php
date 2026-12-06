<?php

namespace App\Http\Controllers;

use App\Models\BrandSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** The public FAQ page, and the Ops editor for it. */
class FaqController extends Controller
{
    public static function published(): \Illuminate\Support\Collection
    {
        // In the visitor's language; English entries until that language has its own.
        $lang = app()->getLocale();
        $q = fn (string $l) => DB::table('faq_entries')->where('published', true)->where('locale', $l)->orderBy('position')->orderBy('id')->get(['id', 'category', 'question', 'answer']);
        $rows = $q($lang);

        return $rows->isEmpty() && $lang !== 'en' ? $q('en') : $rows;
    }

    public function show()
    {
        return view('public.faq', ['brand' => BrandSetting::forApp('customer'), 'groups' => self::published()->groupBy('category')]);
    }

    public function api()
    {
        return response()->json(['data' => self::published()->values()]);
    }

    // ---------------------------------------------------------------- Ops

    private function check(Request $request): void
    {
        abort_unless($request->user()->canAny(['Reply support ticket', 'Manage chat']), 403);
    }

    public function index(Request $request)
    {
        $this->check($request);

        return view('ops.faq', ['rows' => DB::table('faq_entries')->orderBy('locale')->orderBy('position')->orderBy('id')->get(), 'languages' => \App\Support\Locale::supported(), 'pagetitle' => 'FAQ']);
    }

    public function save(Request $request, ?int $entry = null)
    {
        $this->check($request);
        $d = $request->validate(['category' => 'required|string|max:60', 'question' => 'required|string|max:200', 'answer' => 'required|string|max:3000', 'locale' => 'nullable|in:'.implode(',', \App\Support\Locale::supported()),
            'position' => 'nullable|integer|min:0|max:65000', 'published' => 'nullable|boolean']);
        $row = ['category' => trim($d['category']), 'question' => trim($d['question']), 'answer' => trim($d['answer']),
            'position' => (int) ($d['position'] ?? 0), 'published' => $request->boolean('published'), 'updated_at' => now()];
        if (! empty($d['locale']) || ! $entry) {
            $row['locale'] = $d['locale'] ?? \App\Support\Locale::default();
        }
        if ($entry) {
            DB::table('faq_entries')->where('id', $entry)->update($row);
        } else {
            DB::table('faq_entries')->insert($row + ['created_at' => now()]);
        }

        return back()->with('success', 'Saved.');
    }

    public function destroy(Request $request, int $entry)
    {
        $this->check($request);
        DB::table('faq_entries')->where('id', $entry)->delete();

        return back()->with('success', 'Removed.');
    }
}
