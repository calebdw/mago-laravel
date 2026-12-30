<?php

declare(strict_types=1);

namespace Corpus;

use App\Http\Requests\BuiltRequest;
use App\Http\Requests\ChildRequest;
use App\Http\Requests\NestedRequest;
use App\Http\Requests\OpenRequest;
use App\Http\Requests\PatchRequest;
use App\Http\Requests\StoreInvoiceRequest;

function requests_validated(
    NestedRequest $nested,
    PatchRequest $patch,
    ChildRequest $child,
    OpenRequest $open,
    BuiltRequest $built,
): void {
    \Mago\confirm($nested->validated(), "array{'a'?: array{'b'?: array{'c'?: string}}, 'gone'?: mixed, 'ids': list<int|numeric-string>, 'info'?: array{'status'?: null|string}, 'meta': array{'a'?: string}, 'settings'?: array{'theme'?: string}, 'tasks'?: array<array-key, array{'name': string}>, 'text': string, 'title'?: string}");
    \Mago\confirm($patch->validated(), "array{'note'?: string, 'title': string}|array{'note'?: string}");
    \Mago\confirm($child->validated(), "array{0?: false|int(0)|int(1)|string('0')|string('1')|true, 'comment': string, 'extra': string}");
    \Mago\confirm($open->validated(), "array{'any'?: mixed, 'level': mixed, 'limit': int|numeric-string, 'section': int|numeric-string, 'title': string, ...<string, mixed>}");
    \Mago\confirm($built->validated(), 'array<string, mixed>');
}

function requests_keys(StoreInvoiceRequest $request): void
{
    $data = $request->validated();
    \Mago\confirm($data, "array{'author': array{'name': string}, 'body'?: null|string, 'color'?: string('blue')|string('red'), 'copies': int<1, 10>|numeric-string, 'draft'?: null|string, 'kind'?: null|string, 'note': string, 'pages'?: int|numeric-string, 'paid': bool, 'scan': Illuminate\\Http\\UploadedFile, 'size': string('m')|string('s'), 'status': string('active')|string('suspended'), 'tags'?: array<array-key, string>, 'terms': int(1)|string('1')|string('on')|string('true')|string('yes')|true, 'title': string}");
    \Mago\confirm($request->validated('title'), 'string');
    \Mago\confirm($request->validated('author.name'), 'string');
    \Mago\confirm($request->validated('pages'), 'int|null|numeric-string');
    \Mago\confirm($request->validated('pages', 5), 'int|int(5)|numeric-string');
    \Mago\confirm($request->validated('tags.*'), 'mixed');
}

function requests_properties(StoreInvoiceRequest $request, PatchRequest $patch): void
{
    \Mago\confirm($request->title, 'string');
    \Mago\confirm($request->body, 'null|string');
    \Mago\confirm($request->status, "string('active')|string('suspended')");
    \Mago\confirm($request->copies, 'int<1, 10>|numeric-string');
    \Mago\confirm($request->scan, 'Illuminate\Http\UploadedFile');
    \Mago\confirm($request->unknown, 'mixed');
    \Mago\confirm($patch->title, 'null|string');
}

function requests_safe(StoreInvoiceRequest $request, OpenRequest $open): void
{
    \Mago\confirm($request->safe(['title', 'pages']), "array{'pages'?: int|numeric-string, 'title': string}");
    \Mago\confirm($open->safe(['title', 'name']), "array{'name'?: mixed, 'title': string}");
    \Mago\confirm($request->safe()->only(['title', 'pages']), "array{'pages'?: int|numeric-string, 'title': string}");
    \Mago\confirm($request->safe()->only('title', 'nope'), "array{'title': string}");
    \Mago\confirm($request->safe()->input('title'), 'string');
    \Mago\confirm($open->safe()->except('title'), "array{'any'?: mixed, 'level': mixed, 'limit': int|numeric-string, 'section': int|numeric-string, ...<string, mixed>}");
    \Mago\confirm($open->safe()->all(), "array{'any'?: mixed, 'level': mixed, 'limit': int|numeric-string, 'section': int|numeric-string, 'title': string, ...<string, mixed>}");
}
