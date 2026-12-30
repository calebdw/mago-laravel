# Form requests

Your rules already say what the data looks like, so there's nothing to write
twice:

```php
final class StorePostRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string'],
            'status' => ['required', Rule::enum(Status::class)],
            'pages' => 'nullable|integer',
            'tags' => 'array',
            'tags.*' => 'string',
        ];
    }
}
```

```php
$request->validated();
// array{title: string, status: 'draft'|'published',
//       pages?: int|numeric-string|null, tags?: array<string>}

$request->validated('title');         // string
$request->safe()->only(['title']);    // array{title: string}
$request->title;                      // string
```

A few of these may surprise you, but it's what Laravel does:

- **`integer` can still be a string.** A form sends `'5'`, and Laravel checks it
  without changing it.
- **An enum gives you its value**, not the case. Use `$request->enum()` for that.
- **A field without `required` may be missing**, so you'll hear about
  `$data['pages']` until you check for it.

## What we can read

We read the code of `rules()` without running it, because it often needs a real
request. Constants, `parent::rules()`, ternaries, `Rule::when()` and more than
one `return` are all fine.

If part of the array comes from somewhere else, you still get the keys we can
see:

```php
return [
    'title' => 'required|string',
    ...$this->moreRules(),
];
// array{title: string, ...}
```

But if you build the rules up in a variable and return that, you'll get
`array<string, mixed>`. Return the array directly and the types come back.
