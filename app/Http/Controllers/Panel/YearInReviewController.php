<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Stats\YearInReview;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Yıl özeti: kullanıcının kendi dinlenme verisi; başkasının verisine erişim yoktur.
 */
class YearInReviewController extends Controller
{
    public function show(Request $request, YearInReview $review, ?int $year = null): View
    {
        $years = $review->years($request->user());
        $year ??= $years[0] ?? (int) now()->format('Y');

        abort_if($years !== [] && ! in_array($year, $years, true), 404);

        $summary = $years !== [] ? $review->summary($request->user(), $year) : null;

        return view('panel.wrapped.show', [
            'years' => $years,
            'year' => $year,
            'summary' => $summary,
        ]);
    }

    public function image(Request $request, YearInReview $review, int $year): Response
    {
        $summary = $review->summary($request->user(), $year);
        abort_if($summary === null, 404);

        return response($review->storyImage($request->user(), $summary), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="hova-ozet-'.$year.'.png"',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }
}
