<?php

namespace App\Http\Controllers;

use App\Support\DatabaseLogHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Monolog\Level;

class LogController extends Controller
{
    public function __invoke(Request $request)
    {

        $levels = array_map(fn ($level) => strtoupper($level->name), Level::cases());

        $modules = DatabaseLogHandler::MODULES;

        $filters = $request->validate([
            'module' => ['nullable', Rule::in($modules)],
            'level' => ['nullable', Rule::in($levels)],
            'status' => ['nullable', 'integer', 'between:100,599'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'q' => ['nullable', 'string', 'max:150'],
            'include' => ['nullable', 'boolean'],
        ]);

        $logs = DB::table('system_logs');

        if (! $request->boolean('include') && ! in_array($request->integer('status'), [404, 429], true)) {

            $logs->where('tracking_noise', false);

        }

        foreach (['module' => 'module', 'level' => 'level', 'status' => 'http_status'] as $key => $column) {

            if (isset($filters[$key])) {

                $logs->where($column, $filters[$key]);

            }

        }

        if ($date = $request->date('date', '!Y-m-d')) {

            $logs->where('created_at', '>=', $date)->where('created_at', '<', $date->copy()->addDay());

        }

        if (isset($filters['q'])) {

            $like = '%'.$filters['q'].'%';

            $logs->where(fn ($query) => $query->where('message', 'like', $like)
                ->orWhere('context', 'like', $like)->orWhere('exception', 'like', $like));

        }

        $rows = $logs->orderByDesc('id')->cursorPaginate(50)->appends($filters);

        return response()->view('logs', compact('levels', 'modules', 'rows'))
            ->header('Cache-Control', 'private, no-store');

    }
}
