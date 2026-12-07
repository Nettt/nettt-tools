<?php

declare(strict_types=1);

namespace Fixtures\Security;

final class OrderController
{
    public function index($request)
    {
        $orders = Order::query()
            ->whereRaw("status = '{$request->input('status')}'")
            ->whereRaw('total > ?', [$request->integer('min')])
            ->orderBy($request->input('sort'))
            ->get();

        Order::create($request->all());
        $name = $request->file('invoice')->getClientOriginalName();

        return redirect($request->input('return'));
    }
}
