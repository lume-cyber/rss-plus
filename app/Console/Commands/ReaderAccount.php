<?php

namespace App\Console\Commands;

use App\Models\Reader;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class ReaderAccount extends Command
{
    protected $signature = 'rss:reader {action : create, reset, revoke, disable or status} {--rename : Also choose a username on reset}';
    protected $description = 'Manage the local RSS+ reader profile';

    public function handle(): int
    {
        $action = $this->argument('action');
        $reader = Reader::query()->find(1);
        if ($action === 'status') {
            $this->line('Public reading '.(config('rssplus.reader.public') ? 'enabled' : 'disabled'));
            $this->line('Workspace '.(Reader::enabled() ? 'enabled' : 'disabled'));
            if (is_link(public_path('storage')) || file_exists(public_path('storage'))) {
                return $this->failWith('Unsafe public/storage mapping. Remove it before private use.');
            }
            if (!$reader || $reader->disabled_at !== null) {
                return $this->failWith($reader ? 'Profile disabled. Use reset.' : 'No profile. Use create.');
            }
            $this->info('Profile ready.');
            return self::SUCCESS;
        }

        if (!$this->input->isInteractive() || (!app()->runningUnitTests() && !stream_isatty(STDIN))) {
            return $this->failWith('Use an interactive terminal.');
        }
        if (!in_array($action, ['create', 'reset', 'disable', 'revoke'], true)) {
            return $this->failWith('Unknown account action.');
        }
        if ($action === 'create' && $reader) {
            return $this->failWith('Profile already exists. Use reset.');
        }
        if ($action !== 'create' && !$reader) {
            return $this->failWith('No profile. Use create.');
        }

        $changes = [];
        if ($action === 'disable' && !$this->confirm('Disable reader access until a password reset?')) {
            return self::FAILURE;
        }
        if ($action === 'disable') {
            $changes['disabled_at'] = time();
        }
        if ($action === 'create' || $action === 'reset') {
            if ($action === 'create' || $this->option('rename')) {
                $name = strtolower(trim((string) $this->secret('Reader username', false)));
                if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/D', $name)) {
                    return $this->failWith('Use 1–64 letters, digits, dots, underscores or hyphens. Start with a letter or digit.');
                }
                $changes['username'] = $name;
            }
            $password = (string) $this->secret('New password', false);
            if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
                return $this->failWith('Use 12–72 bytes for the password.');
            }
            if (!hash_equals($password, (string) $this->secret('Confirm password', false))) {
                return $this->failWith('Passwords do not match.');
            }
            $changes['password_hash'] = Hash::make($password);
            $changes['disabled_at'] = null;
        }
        if ($action === 'create') {
            try {
                Reader::query()->forceCreate(['id' => 1] + $changes);
            } catch (UniqueConstraintViolationException) {
                return $this->failWith('Profile already exists.');
            }
        } else {
            Reader::query()->whereKey(1)->update($changes + ['auth_version' => DB::raw('auth_version + 1')]);
        }
        $this->info('Reader account updated.');
        return self::SUCCESS;
    }

    private function failWith(string $message): int
    {
        $this->error($message);
        return self::FAILURE;
    }
}
