<?php

declare(strict_types=1);

namespace Crom\Console;

use Crom\Content\User;
use Crom\Contracts\UserRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Creates a control panel user from the command line.
 */
class MakeUserCommand extends Command
{
    protected $signature = 'crom:make-user
        {email? : Email address}
        {--name= : Display name}
        {--password= : Password (prompted when omitted)}
        {--regular : Create a user without super admin rights}';

    protected $description = 'Create a Crom control panel user';

    public function handle(UserRepository $users): int
    {
        $email = $this->value('email', fn () => $this->ask('Email address'));
        $name = $this->value('name', fn () => $this->ask('Name', ucfirst(strstr((string) $email, '@', true) ?: 'Admin')));
        $password = $this->value('password', fn () => $this->secret('Password (at least 8 characters)'));

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            ['email' => ['required', 'email'], 'name' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'min:8']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        if ($users->findByEmail((string) $email)) {
            $this->components->error("A user with the email {$email} already exists.");

            return self::FAILURE;
        }

        $super = ! $this->option('regular');

        User::make()
            ->setEmail((string) $email)
            ->setName((string) $name)
            ->setPassword((string) $password)
            ->setSuper($super)
            ->save();

        $this->components->info(($super ? 'Super admin' : 'User')." {$email} created.");

        return self::SUCCESS;
    }

    private function value(string $key, callable $prompt): mixed
    {
        $value = $key === 'email' ? $this->argument('email') : $this->option($key);

        if (($value === null || $value === '') && $this->input->isInteractive()) {
            $value = $prompt();
        }

        return is_string($value) ? trim($value) : $value;
    }
}
