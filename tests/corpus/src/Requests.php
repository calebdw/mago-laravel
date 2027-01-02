<?php

declare(strict_types=1);

namespace Corpus;

use App\Http\Requests\BuiltRequest;
use App\Http\Requests\ChildRequest;
use App\Http\Requests\NestedRequest;
use App\Http\Requests\OpenRequest;
use App\Http\Requests\PatchRequest;
use App\Http\Requests\StoreInvoiceRequest;
use Illuminate\Contracts\Validation\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Laravel\Mcp\Request as McpRequest;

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
    \Mago\confirm($request->validated('tags.*'), 'list<string>|null');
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
    \Mago\confirm($request->safe()->title, 'string');
    \Mago\confirm($open->safe()->except('title'), "array{'any'?: mixed, 'level': mixed, 'limit': int|numeric-string, 'section': int|numeric-string, ...<string, mixed>}");
    \Mago\confirm($open->safe()->all(), "array{'any'?: mixed, 'level': mixed, 'limit': int|numeric-string, 'section': int|numeric-string, 'title': string, ...<string, mixed>}");
}

/** @param array<string, string> $more */
function requests_inline(Request $request, Factory $factory, array $more, bool $isNew): void
{
    \Mago\confirm($request->validate([
        StoreInvoiceRequest::TITLE => 'required|string',
        'body' => ['nullable', 'string'],
        'scan' => ['required', File::types(['pdf'])->max('25mb')],
        'tags' => ['required', Rule::array()],
        'tags.*' => 'required|integer',
        'kind' => [$isNew ? 'required' : 'nullable', 'string'],
        'code' => ['required', 'string', fn(string $attribute, mixed $value): null => null],
    ]), "array{'body'?: null|string, 'code': string, 'kind'?: null|string, 'scan': Illuminate\\Http\\UploadedFile, 'tags': array<array-key, int|numeric-string>, 'title': string}");
    \Mago\confirm($request->validateWithBag('post', ['title' => 'required|string']), "array{'title': string}");
    \Mago\confirm($request->validate(['title' => 'required|string', ...$more]), "array{'title'?: mixed, ...<string, mixed>}");
    \Mago\confirm($request->validate($more), 'array<array-key, mixed>');

    \Mago\confirm(Validator::make([], ['title' => 'required|string']), "Illuminate\\Validation\\Validator<array{'title': string}>");
    \Mago\confirm(Validator::make([], ['title' => 'required|string'])->validated(), "array{'title': string}");
    \Mago\confirm(Validator::make([], ['title' => 'required|string'])->safe()->all(), "array{'title': string}");
    \Mago\confirm(Validator::make([], ['title' => 'required|string'])->safe(['title']), "array{'title': string}");
    \Mago\confirm(Validator::make($more, $more)->validated(), 'array<string, mixed>');
    \Mago\confirm(Validator::validate([], ['title' => 'required|string']), "array{'title': string}");
    \Mago\confirm($factory->make([], ['title' => 'required|string'])->validate(), "array{'title': string}");
    \Mago\confirm(validator([], ['title' => 'required|string'])->validated(), "array{'title': string}");
}

function requests_validated_properties(Request $request, PatchRequest $patch): void
{
    \Mago\confirm($request->title, 'mixed');
    $request->validate(['title' => 'required|string', 'pages' => 'integer', 'headers' => 'required|string']);
    \Mago\confirm($request->title, 'string');
    \Mago\confirm($request->pages, 'int|null|numeric-string');
    \Mago\confirm($request->unknown, 'mixed');
    \Mago\confirm($request->headers, 'Symfony\Component\HttpFoundation\HeaderBag');
    \Mago\confirm($request->user(), 'App\Models\User|null');
    \Mago\confirm($request->string('title'), 'Illuminate\Support\Stringable');
    \Mago\confirm($request->input('title'), 'mixed');
    $request->validate(['pages' => 'required|integer', 'extra' => 'required|string']);
    \Mago\confirm($request->pages, 'int|numeric-string');
    \Mago\confirm($request->extra, 'string');
    \Mago\confirm($request->title, 'string');
    $patch->validateWithBag('post', ['extra' => 'required|string']);
    \Mago\confirm($patch->extra, 'string');
    \Mago\confirm($patch->title, 'null|string');
    $request->validate(['pages' => 'required|array', 'extra' => 'required|integer']);
    \Mago\confirm($request->pages, 'int|numeric-string');
    \Mago\confirm($request->title, 'string');
}

final class RequestController
{
    use \Illuminate\Foundation\Validation\ValidatesRequests;

    public function store(Request $request): void
    {
        $this->validate($request, ['title' => 'required|string']);
        \Mago\confirm($request->title, 'string');
        $this->validateWithBag('post', $request, ['body' => 'nullable|string']);
        \Mago\confirm($request->body, 'null|string');
        \Mago\confirm($request->title, 'string');
    }

    /** @param Request $known */
    public function storeUnknown(mixed $request, $known): void
    {
        // @mago-expect analysis:mixed-argument
        $this->validate($request, ['title' => 'required|string']);
        $this->validate($known, ['title' => 'required|string']);
        \Mago\confirm($known->title, 'string');
    }
}

/** @param Request&object{page?: int, title: string} $request */
function requests_declared_shape(Request $request): void
{
    $request->validate(['title' => 'required|in:a,b', 'more' => 'required|string']);
    \Mago\confirm($request->title, "string('a')|string('b')");
    \Mago\confirm($request->more, 'string');
}

function mcpRequests(McpRequest $request): void
{
    \Mago\confirm($request->validate(['title' => 'required|string']), "array{'title': string}");
}
