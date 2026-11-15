@props(['action'])

@once
<style>
    .filter-bar {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        align-items: end;
        column-gap: .75rem;
        row-gap: .5rem;
    }

    .filter-bar__field {
        min-width: 0;
    }

    .filter-bar__field--fixed,
    .filter-bar__field--search,
    .filter-bar__actions {
        grid-column: 1 / -1;
    }

    .filter-bar__actions {
        display: flex;
        align-items: center;
        gap: .5rem;
        min-width: 0;
    }

    .filter-bar__actions > * {
        flex: 1 1 0;
        min-width: 0;
        height: 2.25rem;
    }

    @media (min-width: 768px) {
        .filter-bar {
            display: flex;
            flex-wrap: wrap;
            width: 100%;
            gap: .75rem;
        }

        .filter-bar__field {
            flex: 1 1 calc(45% - .75rem);
        }

        .filter-bar__field--search {
            flex: 2 1 calc(45% - .75rem);
        }

        .filter-bar__actions {
            flex: 0 0 auto;
            margin-left: auto;
        }
    }

    @media (min-width: 1024px) {
        .filter-bar {
            display: flex;
            flex-wrap: nowrap;
            width: 100%;
            gap: .75rem;
            padding-block: .375rem;
        }

        .filter-bar__field {
            flex: 1 1 0;
            min-width: 0;
        }

        .filter-bar__field--search {
            flex: 2 1 0;
        }

        .filter-bar__actions {
            flex: 0 0 auto;
            margin-left: auto;
        }

        .filter-bar__actions > * {
            flex: 0 0 auto;
        }

        .filter-bar__actions > button {
            width: 72px;
        }

        .filter-bar__actions > a:last-child {
            width: 36px;
        }
    }
</style>
@endonce

<form method="GET" action="{{ $action }}"
    {{ $attributes->merge(['class' => 'filter-bar rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]']) }}>
    {{ $slot }}
</form>
