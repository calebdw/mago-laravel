# Config

Your app is already booted, so its config is right there. When you ask for a
key, the extension looks it up and tells Mago what kind of value it is:

```php
config('app.name');              // string|null
config('app.debug');             // bool|null
config('session.lifetime', 60);  // int
```

It works with the `Config` facade, `config()->get()` and an injected repository
as well.

## Why is everything nullable?

Because `config()` gives you `null` when a key doesn't exist, and the file on
your server might not have every key yours does. If you *need* a value, Laravel
has methods that throw instead, and those aren't nullable:

```php
Config::string('app.name');       // string
Config::array('session');         // the array, with all its keys
```

## You get the type, not the value

`config('app.name')` is a `string`, not `'Laravel'`. The value is probably
different in production, so your code shouldn't lean on it.

Arrays do keep their keys, since those come from the file and not from your
`.env`.

If a value is `null` on your machine, you'll get `mixed`. It might well be a
string somewhere else, and we can't tell from here.
