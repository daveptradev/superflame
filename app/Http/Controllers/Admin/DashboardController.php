<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Audio;
use App\Models\Event;
use App\Models\LiveSet;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $days = $request->integer('days');
        $days = in_array($days, [7, 30, 90], true) ? $days : 0;
        $metrics = [];
        $today = today();
        $span = $days ?: 30;
        $start = $today->copy()->subDays($span - 1);
        $previous = $start->copy()->subDays($span);

        foreach ([
            'Revenue' => Order::where('payment_status', 'paid'),
            'Orders' => Order::query(),
            'Products' => Product::query(),
            'Livesets' => LiveSet::query(),
        ] as $name => $query) {
            $revenue = $name === 'Revenue';
            $aggregate = $revenue ? 'SUM(total)' : 'COUNT(*)';
            $history = (clone $query)->whereBetween('created_at', [$previous, $today->copy()->endOfDay()])
                ->selectRaw("DATE(created_at) AS day_key, $aggregate AS amount")
                ->groupByRaw('DATE(created_at)')->pluck('amount', 'day_key');
            $series = collect(range(0, $span - 1))->map(fn ($i) => (int) $history->get($start->copy()->addDays($i)->toDateString(), 0)
            );
            $prior = $history->sum() - $series->sum();
            $value = $days ? $series->sum() : ($revenue ? $query->sum('total') : $query->count());
            $peak = max(1, $series->max());
            $points = $series->map(fn ($n, $i) => round(99 * $i / ($span - 1), 1).','.round(33 - 30 * $n / $peak, 1)
            )->implode(' ');
            $metrics[$name] = [
                'value' => $value,
                'change' => $days && $prior > 0 ? round(100 * ($value - $prior) / $prior, 1) : null,
                'points' => $points,
            ];
        }

        return view('admin.dashboard', [
            'metrics' => $metrics,
            'days' => $days,
            'latestOrders' => Order::latest()->limit(5)->get(),
            'latestProducts' => Product::latest()->limit(5)->get(),
            'latestLivesets' => LiveSet::latest()->limit(3)->get(),
        ]);
    }

    public function search(Request $request)
    {
        $term = $request->validate(['q' => 'required|string|min:2|max:100'])['q'];
        $results = [];
        $sources = [
            'orders' => [Order::class, ['midtrans_order_id', 'first_name', 'last_name', 'email']],
            'products' => [Product::class, ['name', 'category']],
            'livesets' => [LiveSet::class, ['title', 'dj', 'event']],
            'events' => [Event::class, ['title', 'location']],
        ];
        if (Schema::hasTable('audios')) {
            $sources['audios'] = [Audio::class, ['title', 'artist']];
        }
        foreach ($sources as $type => [$model, $columns]) {
            $query = $model::query();
            foreach (preg_split('/\s+/', trim($term)) as $word) {
                $query->where(function ($query) use ($columns, $word) {
                    foreach ($columns as $column) {
                        $query->orWhere($column, 'like', "%$word%");
                    }
                    if (is_numeric(ltrim($word, '#'))) {
                        $query->orWhere('id', (int) ltrim($word, '#'));
                    }
                });
            }
            foreach ($query->latest()->limit(5)->get() as $item) {
                $order = $type === 'orders';
                $results[] = [
                    'type' => $type,
                    'name' => $order ? ($item->midtrans_order_id ?: '#'.$item->id).' · '.$item->first_name.' '.$item->last_name : $item->{$columns[0]},
                    'url' => url("admin/$type/$item->id".($order ? '' : '/edit')),
                ];
            }
        }

        return response()->json($results)->header('Cache-Control', 'no-store');
    }
}
