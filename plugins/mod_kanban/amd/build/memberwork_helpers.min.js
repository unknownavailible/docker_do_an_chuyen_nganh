/**
 * Small pure helpers for member-work forms.
 *
 * @module mod_kanban/memberwork_helpers
 */
define([], function() {
    return {
        /**
         * Format a Unix timestamp as a local calendar date for input[type=date].
         * @param {number} timestamp Unix timestamp in seconds.
         * @returns {string}
         */
        formatDateInput: function(timestamp) {
            var date = new Date(Number(timestamp) * 1000);
            var month = String(date.getMonth() + 1).padStart(2, '0');
            var day = String(date.getDate()).padStart(2, '0');
            return date.getFullYear() + '-' + month + '-' + day;
        },
        /**
         * Use the server's permission result as the single create-form rule.
         * @param {Object} data Contribution API response.
         * @returns {boolean}
         */
        canManageMemberWork: function(data) {
            return !!(data && data.canmanagework);
        }
    };
});
