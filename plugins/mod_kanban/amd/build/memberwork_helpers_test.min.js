/**
 * Tests for member-work form helpers.
 */
define(['mod_kanban/memberwork_helpers'], function(helpers) {
    QUnit.module('mod_kanban/memberwork_helpers');

    QUnit.test('formats due date in the local calendar timezone', function(assert) {
        var localdate = new Date(2026, 11, 13, 23, 59, 59);
        var timestamp = Math.floor(localdate.getTime() / 1000);
        assert.strictEqual(helpers.formatDateInput(timestamp), '2026-12-13');
    });

    QUnit.test('uses API permission as the create form rule', function(assert) {
        assert.strictEqual(helpers.canManageMemberWork({canmanagework: true}), true);
        assert.strictEqual(helpers.canManageMemberWork({canmanagework: false}), false);
        assert.strictEqual(helpers.canManageMemberWork(null), false);
    });
});
