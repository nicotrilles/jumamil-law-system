<?php
/** Client picker component: used by the request pages. Needs assets/js/client-picker.js and assets/css/components/picker.css. */
require_once __DIR__ . '/../includes/components.php';

/**
 * Type to search real clients, click to choose.
 * mode 'multi'  = intake form (several clients, each with a role)  -> fields client_id[] and party_role[]
 * mode 'single' = add one client to an existing request            -> fields client_id and party_role
 * $selected = list of ['client_id','full_name','contact_number','party_role'] to show already chosen.
 */
function render_client_picker(string $mode, array $selected = [], array $errors = [], int $roleMax = 50): string
{
    $multi = $mode === 'multi';
    $idName = $multi ? 'client_id[]' : 'client_id';
    $roleName = $multi ? 'party_role[]' : 'party_role';
    $rows = '';
    foreach ($selected as $s) {
        $rows .= '<div class="picker__row" data-id="' . (int)$s['client_id'] . '">'
              . '<input type="hidden" name="' . $idName . '" value="' . (int)$s['client_id'] . '">'
              . '<div class="picker__name"><strong>' . e($s['full_name']) . '</strong>'
              . ($s['contact_number'] ? ' <small class="muted">' . e($s['contact_number']) . '</small>' : '') . '</div>'
              . '<input class="input input--sm picker__role" name="' . $roleName . '" value="' . e($s['party_role'] ?? '') . '" maxlength="' . $roleMax . '" placeholder="Role (optional)" aria-label="Role of ' . e($s['full_name']) . '">'
              . '<button type="button" class="btn btn--sm btn--danger-outline picker__remove">Remove</button></div>';
    }
    return '<div class="picker" data-mode="' . e($mode) . '" data-api="' . e(url('clients/api.php')) . '">'
         . '<div class="picker__selected">' . $rows . '</div>'
         . '<div class="relative"><input type="search" class="input picker__search' . (isset($errors['parties']) ? ' is-invalid' : '') . '" placeholder="Search clients by name or phone number…" autocomplete="off" aria-label="Search clients">'
         . '<div class="list picker__results" hidden></div></div>'
         . field_error($errors, 'parties')
         . '<div class="field__help">Client not listed? <a href="' . e(url('clients/form.php')) . '" target="_blank" rel="noopener">Add a new client</a> (opens in a new tab), then search again.</div>'
         . '</div>';
}
