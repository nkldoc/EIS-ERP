Ext.loadCheckingClosedPeriod = function (field) {
    // Inspection saves and VAT edits are allowed in closed accounting periods.
    field.closedPeriodPending = false;
    field.closedPeriodError = '';
    field.setMinValue(null);
    field.validate();
};
