<?php

namespace App\Http\Controllers\Library;

use App\Services\Library\Reports;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The reports of both libraries: one screen, any report, filtered and paged in the backend. */
class ReportController extends LibraryController
{
    private const EXPORT_LIMIT = 50000;

    public function show(Request $request, string $scope, ?string $report = null)
    {
        $scope = $this->scoped($scope);
        $this->allow($request, $scope);
        $report = isset(Reports::LIST[$scope][$report]) ? $report : array_key_first(Reports::LIST[$scope]);
        $f = $this->filters($request);
        $built = Reports::build($scope, $report, $f);

        if (isset($built['rows'])) {
            $rows = $built['rows'];
            $page = null;
        } else {
            $page = \App\Support\Lists::page($built['query'], 20)->through(fn ($r) => (array) $r);
            $rows = null;
        }

        return Inertia::render('Library/Reports', [
            'scope' => $scope, 'report' => $report, 'list' => Reports::LIST[$scope], 'title' => $built['title'], 'columns' => $built['columns'],
            'page' => $page, 'rows' => $rows, 'summary' => $built['summary'] ?? [], 'filters' => $f,
        ]);
    }

    public function export(Request $request, string $scope, string $report)
    {
        $scope = $this->scoped($scope);
        $this->allow($request, $scope);
        abort_unless(isset(Reports::LIST[$scope][$report]), 404);
        $built = Reports::build($scope, $report, $this->filters($request));

        return response()->streamDownload(function () use ($built) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_column($built['columns'], 'label'), ',', '"', '');
            $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) ? "'" . $v : $v;
            $keys = array_column($built['columns'], 'key');

            $rows = isset($built['rows']) ? $built['rows'] : $built['query']->limit(self::EXPORT_LIMIT)->cursor();
            foreach ($rows as $r) {
                $r = (array) $r;
                fputcsv($out, array_map(fn ($k) => $safe($r[$k] ?? ''), $keys), ',', '"', '');
            }
            fclose($out);
        }, "library-{$scope}-{$report}-" . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        [$from, $to] = $this->from($request);

        return ['search' => trim((string) $request->input('search')), 'from' => $from, 'to' => $to];
    }
}
