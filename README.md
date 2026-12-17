# Logtakes for Laravel

Report Laravel exceptions to your project's Issues dashboard. Each occurrence includes the exception class, message subject to privacy settings, application-relative source location, and stack frames.

Requires PHP 8.3+ within the PHP 8 series and Laravel 13. The integration has been exercised with PHP 8.4 and Laravel 13.46.

## Install

Run this command in your Laravel application to install from Packagist:

```bash
composer require logtakes/logtakes-laravel
```

## Connect your project

1. In Logtakes, open the project's SDK setup and select **Laravel**. Under **Data Sources**, an organization owner can choose **Create server DSN**.
2. Set the DSN in the server's private environment. Use an HTTPS ingest endpoint reachable from your deployment.

   ```dotenv
   LOGTAKES_DSN=<your-server-dsn>
   ```

3. In bootstrap/app.php, add the following line inside the existing withExceptions callback:

   ```php
   \Logtakes\Laravel\Integration::handles($exceptions);
   ```

4. If the deployment caches configuration, rebuild it with php artisan config:cache. Restart long-running workers so they pick up the change.

## Verify

```bash
php artisan logtakes:test
```

The command reports a controlled exception through Laravel. A successful run prints the project, event ID, source location and issue URL. Open that URL and compare **Error context → Message** and the first **Stack trace** frame with the command output. If the command reports a missing receipt, check the reporting callback and the application's exception filters.

## Privacy and delivery

Starting with v0.1.2, the reporter removes embedded server paths from generated closure and anonymous class names before sending or queueing exceptions. Relative file locations, line numbers and request IDs remain available. Existing reports are unchanged.

The SDK masks ordinary exception messages by default. To allow a fixed, non-sensitive message, publish the configuration and add the exact literal to the public_messages array:

```bash
php artisan vendor:publish --tag=logtakes-config
```

HTTP reports are sent during application termination with a bounded timeout. To deliver through an existing asynchronous Laravel queue, set LOGTAKES_QUEUE_CONNECTION to its configured connection name and run a worker with the same DSN. LOGTAKES_RELEASE optionally identifies the deployed build.

Use a genuine asynchronous connection such as Redis and run its worker. The `sync` connection delivers inline. Without a queue, the normal web fallback runs at termination and still occupies a PHP worker. Queue failures leave the original application exception in place.

## Link a request to replay (v0.1.1+)

Use the browser SDK's trackedFetch for the same project and forward the X-Logtake-Request-Id header unchanged. During HTTP exception reporting the SDK reads this UUID automatically. A matching recorded request is required for a replay link.

For queued jobs, copy the UUID into the job payload when dispatching it. In the job failure callback, pass that value explicitly to the reporter.

```php
public function failed(\Throwable $error): void
{
    app(\Logtakes\Laravel\Reporter::class)->capture($error, $this->requestId);
}
```

Report an exception once. Avoid a second automatic report of the same failure. Omit credentials and request bodies from the job context. Invalid UUIDs are ignored.

## License

[MIT](LICENSE)
