<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Process;

test('names must match the model or application class they hold', function (): void {
    $directory = $this->temporaryDirectoryPath('type-naming');
    $this->ensureDirectory($directory);

    $source = <<<'PHP'
        <?php

        declare(strict_types=1);

        use App\Enums\UserRole;
        use App\Models\User;
        use App\Modules\Shared\Data\UserViewData;
        use Illuminate\Database\Eloquent\Casts\Attribute;
        use Illuminate\Database\Eloquent\Collection;
        use Illuminate\Database\Eloquent\Model;
        use Illuminate\Pagination\LengthAwarePaginator;

        abstract class ParentContract
        {
            abstract public function handle(User $subject): void; // reported
        }

        final class Naming extends ParentContract
        {
            public User $user;
            public ?User $owner = null; // reported

            public function __construct(public User $actorUser, public User $actor) {} // reported

            public function handle(User $subject): void {}

            /** @param LengthAwarePaginator<int, User> $lengthAwarePaginator */
            public function paginate(LengthAwarePaginator $lengthAwarePaginator, object $target): void
            {
                /** @var list<User> $users */
                $users = $lengthAwarePaginator->items();
                /** @var list<User> $models */
                $models = $lengthAwarePaginator->items(); // reported
                $rows = $lengthAwarePaginator->items(); // reported
            }

            public static function fromModel(User $user): self
            {
                return new self($user, $user);
            }

            private function serializeModel(User $user): int // reported
            {
                return $user->id;
            }

            private function owner(): User // reported
            {
                return $this->user;
            }

            private function ownerUser(): User
            {
                return $this->user;
            }
        }

        function admin(): User // reported
        {
            return User::factory()->create();
        }

        function adminUser(): User
        {
            return User::factory()->create();
        }

        function notify(User ...$recipients): void {} // reported

        function generic(Model $model, Model $user, User|Naming $either): void {} // reported

        $user = User::factory()->create();
        $adminUser = User::factory()->create();
        $admin = User::factory()->create(); // reported
        $model = $user->fresh(); // reported
        $userId = $user->id;
        $users = User::factory()->count(2)->create();
        $usersByRole = ['admin' => $user];
        $admins = User::query()->get(); // reported
        $user = User::query()->get(); // reported

        foreach ($users as $index => $member) { // reported
            echo $member->id;
        }

        [$firstUser, $second] = [$adminUser, $user]; // reported

        array_map(static fn (User $record): int => $record->id, [$user]); // reported
        $users->each(static function (User $user, int $key): void {});

        final class Payload
        {
            public ?UserRole $role = null;

            public function __construct(public UserRole $fallback) {}
        }

        function label(UserRole $role): string // reported
        {
            return $role->value;
        }

        foreach (UserRole::cases() as $case) { // reported
            echo label($case);
        }

        $userRole = UserRole::Admin;
        $defaultUserRole = UserRole::User;
        $roles = UserRole::cases(); // reported
        $view = UserViewData::fromModel($adminUser); // reported
        $items = [$view];

        beforeEach(function (): void {
            $this->user = User::factory()->create();
            $this->admin = User::factory()->create(); // reported
        });
        PHP;
    file_put_contents($directory.'/naming.php', $source);
    file_put_contents($directory.'/phpstan.neon', sprintf("includes:\n    - %s\nparameters:\n    tmpDir: %s/cache\n", base_path('phpstan.neon.dist'), $directory));

    $processResult = Process::path(base_path())->timeout(180)->run([
        PHP_BINARY, 'vendor/bin/phpstan', 'analyse', '--configuration='.$directory.'/phpstan.neon',
        '--error-format=json', '--no-progress', '--memory-limit=1G', $directory.'/naming.php',
    ]);

    /** @var array{files: array<string, array{messages: list<array{line: int, identifier?: string}>}>} $report */
    $report = json_decode($processResult->output(), true, flags: JSON_THROW_ON_ERROR);

    $reportedLines = collect($report['files'])
        ->flatMap(static fn (array $file): array => $file['messages'])
        ->filter(static fn (array $message): bool => str_starts_with($message['identifier'] ?? '', 'typeNaming.'))
        ->pluck('line')
        ->sort()
        ->values()
        ->all();

    $expectedLines = collect(explode("\n", $source))
        ->filter(static fn (string $line): bool => str_ends_with($line, '// reported'))
        ->keys()
        ->map(static fn (int $index): int => $index + 1)
        ->all();

    expect($reportedLines)->toBe($expectedLines);
});
