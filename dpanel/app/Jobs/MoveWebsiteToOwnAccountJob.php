<?php

namespace App\Jobs;

use App\Models\CronJob;
use App\Models\Notification;
use App\Models\User;
use App\Models\Website;
use App\Services\Cron\CronSystemService;
use App\Services\Filemanager\FilemanagerService;
use App\Services\PathService;
use App\Services\Website\LaravelQueueService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Moves a website's folder out of a shared account into one of its own
 * (/home/<new user>/public_html). drust renames the folder, so nothing is
 * zipped or copied and size does not matter. The website, its aliases, cron
 * jobs and queue workers then switch to the new user. Databases stay as they
 * are: they belong to MySQL users, not to the Linux one.
 *
 * The new account already exists (WebsiteMigrationService creates it). If the
 * move fails the website keeps its old folder and account. Progress is the
 * "processing" notification the move started with, updated when it ends.
 */
class MoveWebsiteToOwnAccountJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public int $tries = 1;

    public function __construct(
        public string $notificationId,
        public string $websiteId,
        public int $userId,
        public string $newOwner,
    ) {
        $this->onQueue('heavy');
    }

    public function handle(FilemanagerService $files): void
    {
        $user = User::find($this->userId);
        $website = Website::query()->find($this->websiteId);
        if ($user === null || $website === null) {
            $this->finish('failed', 'Moving a website to its own account failed', 'The website was not found.');

            return;
        }

        $oldOwner = (string) $website->site_owner;
        $oldRoot = rtrim((string) $website->root_path, '/');
        $oldHome = rtrim((string) $website->project_root, '/');
        $newHome = PathService::siteHome($this->newOwner);
        $newRoot = $newHome.'/public_html';
        $hasWorkers = $website->queueWorkers()->exists();

        try {
            // Workers run from the old folder as the old user.
            if ($hasWorkers) {
                app(LaravelQueueService::class)->removeAll($website);
            }
            $files->moveBetweenAccounts($oldOwner, $oldRoot, $this->newOwner, $newRoot);
        } catch (Throwable $e) {
            if ($hasWorkers) {
                $this->syncWorkers($website);
            }
            $this->finish('failed', "Moving {$website->domain} to its own account failed", $e->getMessage().' The website still runs from '.$oldRoot.'.');

            return;
        }

        $this->switchOwner($website, $newHome, $newRoot);
        $this->moveCronJobs($website, $oldRoot, $oldHome, $newRoot, $newHome);
        if ($hasWorkers) {
            $this->syncWorkers($website);
        }
        try {
            $files->fixWebsitePermissions($this->newOwner, $newRoot);
        } catch (Throwable $e) {
            Log::info('Account move: permissions not reset', ['website_id' => $website->id, 'error' => $e->getMessage()]);
        }

        $this->finish('completed', "{$website->domain} moved to its own account", "The website now runs as {$this->newOwner} from {$newRoot}.");
    }

    /** The move's notification, now done or failed and unread again. */
    private function finish(string $status, string $title, string $message): void
    {
        Notification::query()->whereKey($this->notificationId)
            ->update(['status' => $status, 'title' => $title, 'message' => $message, 'read_at' => null, 'updated_at' => now()]);
    }

    /** The site and its aliases now run as the new user from its folder. */
    private function switchOwner(Website $website, string $newHome, string $newRoot): void
    {
        DB::transaction(function () use ($website, $newHome, $newRoot): void {
            $own = ['site_owner' => $this->newOwner, 'root_path' => $newRoot, 'project_root' => $newHome];
            // With an account of its own it no longer depends on a parent site.
            $website->forceFill($own + ['type' => 'primary', 'parent_id' => null])->save();
            Website::query()->where('parent_id', (string) $website->id)->whereIn('type', ['alis', 'alias'])->get()
                ->each(fn (Website $alias) => $alias->forceFill($own)->save());
        });
    }

    /** Re-installed under the new user, with paths into the old folder pointed at the new one. */
    private function moveCronJobs(Website $website, string $oldRoot, string $oldHome, string $newRoot, string $newHome): void
    {
        $cron = app(CronSystemService::class);
        foreach (CronJob::query()->where('website_id', (string) $website->id)->get() as $job) {
            // Longest first, so the folder wins over the home it sits in.
            $command = strtr((string) $job->command, [$oldRoot => $newRoot, $oldHome.'/' => $newHome.'/']);
            try {
                $cron->delete((string) $job->id);
                $job->forceFill(['command' => $command])->save();
                $cron->sync($job, $website->fresh());
            } catch (Throwable $e) {
                Log::warning('Account move: cron job not moved', ['cron_id' => $job->id, 'error' => $e->getMessage()]);
            }
        }
    }

    private function syncWorkers(Website $website): void
    {
        try {
            app(LaravelQueueService::class)->sync($website->fresh());
        } catch (Throwable $e) {
            Log::warning('Account move: queue workers not restarted', ['website_id' => $website->id, 'error' => $e->getMessage()]);
        }
    }
}
