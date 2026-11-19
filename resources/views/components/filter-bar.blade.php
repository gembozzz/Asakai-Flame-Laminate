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

    .filter-bar__toggle {
        display: inline-flex;
        grid-column: 1 / -1;
        height: 2.25rem;
        align-items: center;
        justify-content: center;
        gap: .4rem;
        border-radius: .5rem;
        border: 1px solid rgb(209 213 219);
        background: transparent;
        font-size: .875rem;
        font-weight: 500;
    }

    .filter-bar__badge {
        min-width: 1.25rem;
        height: 1.25rem;
        border-radius: 999px;
        background: rgb(59 130 246);
        padding-inline: .35rem;
        color: white;
        font-size: .75rem;
        line-height: 1.25rem;
        text-align: center;
    }

    .filter-bar__field,
    .filter-bar > label {
        min-width: 0;
    }

    .filter-bar__field input,
    .filter-bar__field select,
    .filter-bar > label input,
    .filter-bar > label select {
        height: 2.25rem;
        width: 100%;
        margin-top: .25rem;
        border-radius: .5rem;
        padding-inline: .625rem;
        font-size: .875rem;
    }

    .filter-bar__field,
    .filter-bar > label {
        display: block;
        font-size: .75rem;
        line-height: 1rem;
        font-weight: 500;
    }

    .filter-bar__actions {
        display: flex;
        align-items: center;
        grid-column: 1 / -1;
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

        .filter-bar__toggle {
            display: none;
        }

        .filter-bar__field,
        .filter-bar > label {
            flex: 1 1 calc(45% - .75rem);
        }

        .filter-bar__field--search {
            flex: 2 1 calc(45% - .75rem);
        }

        .filter-bar__field--segment {
            flex: 0 0 auto;
        }

        .filter-bar__actions {
            flex: 0 0 auto;
            margin-left: auto;
        }

        .filter-bar__actions > * {
            flex: 0 0 auto;
        }
    }

    @media (min-width: 1024px) {
        .filter-bar {
            flex-wrap: wrap;
            gap: .75rem;
        }

        .filter-bar__actions > button,
        .filter-bar__actions > a {
            width: 72px;
        }

        .filter-bar__actions > a:last-child {
            width: 36px;
        }
    }

    @media (min-width: 1280px) {
        .filter-bar {
            flex-wrap: nowrap;
            align-items: end;
            gap: .5rem;
            padding: .75rem;
        }

        .filter-bar__field,
        .filter-bar > label {
            flex: 1 1 0;
        }

        .filter-bar__field--search {
            flex: 1.5 1 0;
        }

        .filter-bar__field--segment {
            flex: 0 0 auto;
        }

        .filter-bar__actions {
            flex: 0 0 auto;
            margin-left: 0;
        }
    }

    @media (max-width: 767px) {
        .filter-bar__field--segment {
            grid-column: 1 / -1;
        }

        .filter-bar.filter-bar--collapsed > .filter-bar__field,
        .filter-bar.filter-bar--collapsed > label,
        .filter-bar.filter-bar--collapsed > .filter-bar__actions {
            display: none;
        }

        .filter-bar__actions {
            width: 100%;
        }

        .filter-bar__actions > * {
            flex: 1 1 0;
            width: auto;
        }
    }
</style>
@endonce

<form method="GET" action="{{ $action }}"
    {{ $attributes->merge(['class' => 'filter-bar filter-bar--collapsed rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-800 dark:bg-white/[0.03]']) }}>
    <button type="button" class="filter-bar__toggle" aria-expanded="false" title="Filter">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M4 5h16l-6.25 7.25V19l-3.5 1.5v-8.25L4 5Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
        </svg>
        Filter
        <span class="filter-bar__badge" hidden>0</span>
    </button>
    {{ $slot }}
</form>

@once
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.filter-bar').forEach(function (form) {
        var toggle = form.querySelector('.filter-bar__toggle');
        var badge = form.querySelector('.filter-bar__badge');
        if (!toggle) return;

        var update = function () {
            var count = 0;
            form.querySelectorAll('input, select').forEach(function (field) {
                if (field.type === 'hidden' || field.type === 'submit' || field.type === 'button') return;
                if (field.type === 'checkbox' || field.type === 'radio') {
                    if (field.checked) count++;
                } else if (field.value) {
                    count++;
                }
            });
            form.querySelectorAll('[data-filter-segment]').forEach(function (segment) {
                var value = segment.querySelector('[data-segment-value]');
                if (value && value.value !== segment.dataset.default) count++;
            });
            badge.textContent = count;
            badge.hidden = count === 0;
        };

        toggle.addEventListener('click', function () {
            var expanded = toggle.getAttribute('aria-expanded') === 'true';
            toggle.setAttribute('aria-expanded', expanded ? 'false' : 'true');
            form.classList.toggle('filter-bar--collapsed', expanded);
        });
        form.addEventListener('change', update);
        form.addEventListener('input', update);
        update();
    });
});
</script>
@endonce
