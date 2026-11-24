<x-ui.submission-success
    :kind="$kind ?? 'Request'"
    :id="$id ?? null"
    :title="$title ?? null"
    :intro="$intro ?? null"
    :reference="$reference ?? ''"
    :assigned-to="$assignedTo ?? null"
    :steps="$steps ?? []"
    :list-url="$listUrl ?? '#'"
    :view-url="$viewUrl ?? '#'"
    :view-label="$viewLabel ?? null"
/>
