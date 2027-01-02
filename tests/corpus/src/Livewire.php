<?php

declare(strict_types=1);

namespace Livewire\Attributes {
    #[\Attribute]
    final class Computed {}
}

namespace Livewire {
    abstract class Component
    {
        public function __get(string $name): mixed
        {
            return $name;
        }
    }
}

namespace Corpus {
    use App\Models\User;
    use Illuminate\Database\Eloquent\Collection;
    use Livewire\Attributes\Computed;
    use Livewire\Component;

    final class UserList extends Component
    {
        /** @return Collection<int, User> */
        #[Computed]
        public function activeUsers(): Collection
        {
            return User::all();
        }

        public function getTotalProperty(): int
        {
            return 1;
        }

        public function plain(): int
        {
            return 1;
        }

        public function render(): void
        {
            \Mago\confirm($this->activeUsers, 'Illuminate\Database\Eloquent\Collection<int, App\Models\User>');
            \Mago\confirm($this->total, 'int');
            // @mago-expect analysis:non-documented-property
            \Mago\confirm($this->plain, 'mixed');
        }
    }
}
