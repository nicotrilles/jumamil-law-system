<?php
// UNIT TESTS: fixed permission boundaries and the editable permission catalog.
const PU = 'Unit (permissions)';

test(PU, 'Office Staff default permissions preserve the established processing role', function () {
    foreach (['client.manage', 'request.manage', 'document.manage', 'document.print', 'document.signatories', 'registration.manage', 'archive.manage'] as $permission) {
        expect_true(in_array(ROLE_STAFF, PERMISSION_ROLES[$permission], true), "$permission belongs to Office Staff by default");
    }
});
test(PU, 'protected Attorney permissions cannot be edited or granted to Office Staff', function () {
    foreach (['document.review', 'document.confirm_signing', 'archive.verify', 'template.manage', 'accounts.manage', 'audit.view', 'permissions.manage'] as $permission) {
        expect_true(permission_is_protected($permission), "$permission is protected");
        expect_true(in_array(ROLE_ATTORNEY, PROTECTED_PERMISSION_ROLES[$permission], true), "$permission stays Attorney-only");
        expect_true(!in_array($permission, permission_editable_keys(), true), "$permission is not editable");
    }
});
test(PU, 'all catalog permissions belong to exactly one default role', function () {
    foreach (PERMISSION_ROLES as $permission => $roles) { expect_same(1, count($roles), "$permission should have one default role"); }
    expect_same([], array_diff(array_keys(PERMISSION_ROLES), array_keys(PERMISSION_DESCRIPTIONS)));
});
test(PU, 'signed-out access stays denied without querying the permission database', function () {
    expect_same(false, can(null, 'accounts.manage'));
    expect_same(false, can(null, 'client.manage'));
});
