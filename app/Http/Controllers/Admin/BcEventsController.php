<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveBcEventRequest;
use App\Models\BcEvent;
use Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class BcEventsController extends Controller
{
    public function index()
    {
        abort_if(Gate::denies('bc_event_access'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $events = BcEvent::orderByDesc('starts_on')->get();

        return view('admin.bcEvents.index', compact('events'));
    }

    public function create()
    {
        abort_if(Gate::denies('bc_event_create'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $event = new BcEvent(['prizes' => config('challenge.default_prizes')]);

        return view('admin.bcEvents.form', compact('event'));
    }

    public function store(SaveBcEventRequest $request)
    {
        $rules = BcEvent::whereNotNull('rules')->latest('starts_on')->value('rules');

        BcEvent::create($request->eventData() + ['rules' => $rules]);

        return redirect()->route('admin.bc-events.index')->with('message', 'Etkinlik eklendi.');
    }

    public function edit(BcEvent $bcEvent)
    {
        abort_if(Gate::denies('bc_event_edit'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        return view('admin.bcEvents.form', ['event' => $bcEvent]);
    }

    public function update(SaveBcEventRequest $request, BcEvent $bcEvent)
    {
        $bcEvent->update($request->eventData());
        Cache::forget($bcEvent->boardCacheKey());

        return redirect()->route('admin.bc-events.index')->with('message', 'Etkinlik kaydedildi.');
    }

    public function editRules(BcEvent $bcEvent)
    {
        abort_if(Gate::denies('bc_event_edit'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        return view('admin.bcEvents.rules', ['event' => $bcEvent]);
    }

    public function updateRules(Request $request, BcEvent $bcEvent)
    {
        abort_if(Gate::denies('bc_event_edit'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $bcEvent->update($request->validate(['rules' => ['nullable', 'string', 'max:20000']]));

        return redirect()->route('admin.bc-events.index')->with('message', 'Kurallar kaydedildi.');
    }

    public function destroy(BcEvent $bcEvent)
    {
        abort_if(Gate::denies('bc_event_delete'), Response::HTTP_FORBIDDEN, '403 Forbidden');

        $bcEvent->delete();

        return redirect()->route('admin.bc-events.index')->with('message', 'Etkinlik silindi.');
    }
}
