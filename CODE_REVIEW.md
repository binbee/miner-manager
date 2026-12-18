# Part 2: Code review

## Snippet 1: `updatePool`

```php
public function updatePool(Request $request, $minerId) {
    $miner = Miner::find($minerId);
    $miner->pool_url = $request->pool_url;
    $miner->worker = $request->worker;
    $miner->save();
    return back();
}
```

### Problems

| # | Problem | Impact |
|---|---------|--------|
| 1 | **No authorization (IDOR).** Any logged-in user can pass any `$minerId` and change someone else's miner. If the route isn't behind `auth`, even guests can. | Attacker redirects other users' hash power to their own pool (theft). Critical. |
| 2 | **`find()` with no null check.** A missing ID returns `null`, then `$miner->pool_url = ...` throws a fatal error. | 500 error; leaks stack trace if `APP_DEBUG=true`. |
| 3 | **No validation of `pool_url`.** Any string is stored: `http://`, `javascript:`, a 10 MB string, a hostile internal address. | Bad data, stored XSS if rendered unescaped, risk if a backend later connects to this URL. |
| 4 | **No validation of `worker`.** Also, a missing field overwrites the column with `null`. | Data corruption. |
| 5 | **Raw request input, no whitelist.** Values come straight from `$request->...` instead of validated data. | Easy to extend unsafely later (e.g. `update($request->all())`). |
| 6 | **No audit log.** No record of who changed what, when, from which IP. | No traceability for a security-sensitive change. |
| 7 | **No rate limiting.** | Brute-force ID probing and abuse. |
| 8 | **No transaction or row lock.** Concurrent requests can interleave, so old and new values in any log would be wrong. | Inconsistent audit trail. |
| 9 | **Untyped `$minerId`, no route model binding.** | Manual lookups invite mistakes like #1 and #2. |
| 10 | **No user feedback.** `back()` with no status or errors. | Poor UX, silent failures. |

Note on 403 vs 404: returning 403 confirms a miner exists; returning 404 for other users' miners
(`$request->user()->miners()->findOrFail($id)`) hides that. I use a policy with 403 for clarity and
test it explicitly.

### Fixed version

```php
// routes/web.php
Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
    ->middleware(['auth', 'throttle:pool-change'])
    ->name('miners.pool.update');

// app/Http/Requests/UpdatePoolRequest.php
public function authorize(): bool
{
    $miner = $this->route('miner');
    return $miner instanceof Miner && $this->user()->can('update', $miner);
}

public function rules(): array
{
    return ['pool_url' => ['required', 'string', 'max:255', new StratumPoolUrl]];
}

// app/Http/Controllers/MinerController.php
public function updatePool(UpdatePoolRequest $request, Miner $miner): RedirectResponse
{
    $this->authorize('update', $miner);          // second layer, same policy

    DB::transaction(function () use ($request, $miner) {
        $locked = Miner::whereKey($miner->id)->lockForUpdate()->firstOrFail();
        $new = $request->validated('pool_url');

        if ($locked->pool_url === $new) {
            return;                               // no change, no log row
        }

        PoolAuditLog::create([
            'user_id'    => $request->user()->id,
            'miner_id'   => $locked->id,
            'old_value'  => $locked->pool_url,
            'new_value'  => $new,
            'ip_address' => $request->ip(),
        ]);

        $locked->update(['pool_url' => $new]);
    });

    return back()->with('status', 'pool-updated');
}
```

The working version of this is `MinerController::updatePool` in this repo, with tests in
`tests/Feature/MinerTest.php`.

---

## Snippet 2: `avatar`

```php
public function avatar(Request $request) {
    $file = $request->file('avatar');
    $file->move(public_path('uploads'), $file->getClientOriginalName());
    return back();
}
```

### Problems

| # | Problem | Impact |
|---|---------|--------|
| 1 | **Saves into `public/`.** Everything there is served by the web server. | An uploaded `shell.php` runs as PHP: remote code execution. Critical. |
| 2 | **Uses the client's filename.** The attacker controls name and extension. | `shell.php`, `x.phtml`, `.htaccess`, `shell.php.jpg` on a misconfigured server, `../` path tricks, null bytes, odd Unicode. |
| 3 | **No validation at all.** Any type and any size. | Executables, HTML, SVG with JavaScript (stored XSS), huge files (disk and memory DoS). |
| 4 | **Filename collisions.** Two users uploading `me.jpg` overwrite each other. | One user can replace another's file; also lets an attacker overwrite existing files. |
| 5 | **Nothing is linked to the user.** No DB record, no ownership. | The "avatar" feature doesn't work and files can't be managed or deleted. |
| 6 | **File content is never inspected.** A PHP file renamed to `.jpg`, or an image with PHP hidden in a comment or trailing bytes, is stored as is. | Polyglot payloads; dangerous if the server ever executes or sniffs it. |
| 7 | **`$request->file('avatar')` can be `null`.** | Fatal error when the field is missing. |
| 8 | **No `isValid()` check.** Failed or partial uploads aren't handled. | Errors and odd states. |
| 9 | **Old files never deleted.** | Disk fills up; deleted users' data lingers. |
| 10 | **No size or dimension limit.** | Decompression bomb (a tiny file that expands to gigabytes in memory). |
| 11 | **EXIF metadata kept.** | Leaks GPS location and device data. |
| 12 | **No auth or rate limit.** | Anonymous or repeated uploads fill the disk. |

### Fixed version

```php
// routes/web.php
Route::post('/profile/avatar', [AvatarController::class, 'update'])
    ->middleware(['auth', 'throttle:avatar-upload']);

// app/Http/Requests/UpdateAvatarRequest.php
public function rules(): array
{
    return [
        'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:2048',
                     'dimensions:max_width=4000,max_height=4000'],
    ];
}

// app/Http/Controllers/AvatarController.php
public function update(UpdateAvatarRequest $request): RedirectResponse
{
    $user = $request->user();
    $path = $request->file('avatar')->getRealPath();

    // 1. Decide the type from the file CONTENT, never from the client's name or MIME type.
    $info = @getimagesize($path);
    if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
        throw ValidationException::withMessages(['avatar' => 'Invalid image.']);
    }

    // 2. Decode the pixels with GD. A fake image (PHP renamed to .jpg) fails here.
    $source = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($path) : @imagecreatefrompng($path);
    if ($source === false) {
        throw ValidationException::withMessages(['avatar' => 'Invalid image.']);
    }

    // 3. Re-encode into a brand new JPEG. Only pixel data is written, so any PHP code hidden
    //    in comments, metadata or trailing bytes is gone, and EXIF data is dropped too.
    ob_start();
    imagejpeg($source, null, 85);
    $bytes = ob_get_clean();
    imagedestroy($source);

    // 4. Random name and an extension WE choose. Stored on the private disk (outside public/).
    $newPath = 'avatars/'.Str::uuid().'.jpg';
    Storage::disk('local')->put($newPath, $bytes);

    if ($user->avatar_path) {
        Storage::disk('local')->delete($user->avatar_path);
    }
    $user->forceFill(['avatar_path' => $newPath])->save();

    return back()->with('status', 'avatar-updated');
}

// Serving: an authenticated controller action streams the file with a fixed
// Content-Type (image/jpeg) and X-Content-Type-Options: nosniff. The path comes
// from the logged-in user's own record, never from the request.
```

### Defence in depth (server side)
- The upload is not under the web root, so no URL can reach it directly.
- Even for public storage, nginx should refuse to run PHP from upload folders:
  `location ~* ^/storage/.*\.php$ { deny all; }`.
- The PHP-FPM user can write only to `storage/` and `bootstrap/cache/`, nowhere else.