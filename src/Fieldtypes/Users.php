<?php

declare(strict_types=1);

namespace Crom\Fieldtypes;

use Crom\Content\User;
use Crom\Contracts\UserRepository;

/**
 * Links to CP users. Stored as id(s); augmented to User objects.
 */
class Users extends Fieldtype
{
    protected static string $handle = 'users';

    public function __construct(private readonly UserRepository $users) {}

    public function graphqlType(\Crom\GraphQL\TypeManager $types, string $typeNamePrefix): \GraphQL\Type\Definition\Type
    {
        $ref = $types->remember('UserRef', fn () => new \GraphQL\Type\Definition\ObjectType([
            'name' => 'UserRef',
            'fields' => [
                'id' => \GraphQL\Type\Definition\Type::nonNull(\GraphQL\Type\Definition\Type::string()),
                'name' => \GraphQL\Type\Definition\Type::string(),
                'email' => \GraphQL\Type\Definition\Type::string(),
            ],
        ]));

        return $this->single() ? $ref : \GraphQL\Type\Definition\Type::listOf($ref);
    }

    public function resolveGraphql(mixed $value, array $args = []): mixed
    {
        $augmented = $this->augment($value);
        $map = function ($user) {
            if (! $user instanceof User) {
                return null;
            }

            return ['id' => $user->id(), 'name' => $user->name(), 'email' => $user->email()];
        };

        if ($augmented instanceof User) {
            return $map($augmented);
        }

        return array_values(array_filter(array_map($map, (array) $augmented)));
    }

    public static function description(): string
    {
        return 'Links to control panel users.';
    }

    public function configFields(): array
    {
        return [
            'max_items' => ['type' => 'integer', 'display' => 'Maximum users', 'instructions' => '1 stores a single user instead of a list.'],
        ];
    }

    public function maxItems(): ?int
    {
        $max = $this->config('max_items');

        return $max === null ? null : max(1, (int) $max);
    }

    public function single(): bool
    {
        return $this->maxItems() === 1;
    }

    public function rules(): array
    {
        return $this->maxItems() && ! $this->single() ? ['array', 'max:'.$this->maxItems()] : [];
    }

    public function process(mixed $value): mixed
    {
        $ids = array_values(array_unique(array_filter((array) $value, fn ($v) => is_string($v) && $v !== '')));

        if ($this->maxItems()) {
            $ids = array_slice($ids, 0, $this->maxItems());
        }

        return $this->single() ? ($ids[0] ?? null) : $ids;
    }

    public function preProcess(mixed $value): mixed
    {
        return array_values(array_filter((array) $value, fn ($v) => is_string($v) && $v !== ''));
    }

    public function augment(mixed $value): mixed
    {
        $ids = array_values(array_filter((array) $value, 'is_string'));
        $found = [];

        foreach ($ids as $id) {
            $user = $this->users->find($id);
            if ($user instanceof User) {
                $found[] = $user;
            }
        }

        return $this->single() ? ($found[0] ?? null) : $found;
    }

    public function preload(mixed $value): array
    {
        $ids = array_values(array_filter((array) $value, 'is_string'));
        $selected = [];

        foreach ($ids as $id) {
            $user = $this->users->find($id);
            if ($user) {
                $selected[] = ['id' => $user->id(), 'name' => $user->name(), 'email' => $user->email()];
            }
        }

        $options = $this->users->all()->map(fn (User $user) => [
            'id' => $user->id(),
            'name' => $user->name(),
            'email' => $user->email(),
        ])->values()->all();

        return ['selected' => $selected, 'options' => $options];
    }
}
