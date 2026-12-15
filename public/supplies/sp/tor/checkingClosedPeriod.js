Ext.loadCheckingClosedPeriod = function (field) {
    if (Ext.isCheckingChildNumber && Ext.isCheckingChildNumber()) return;
    // An issued inspection keeps its historical date even after that month closes.
    if (String(field.existingCheckingCode || '').replace(/^\s+|\s+$/g, '') !== '') {
        field.closedPeriodPending = false;
        field.closedPeriodError = '';
        field.validate();
        return;
    }
    field.closedPeriodPending = true;
    field.closedPeriodError = 'กำลังตรวจสอบรอบปิดเดือน กรุณารอสักครู่';
    Ext.Ajax.request({
        url: 'tor/api/checkingClosedPeriod.php',
        method: 'GET',
        callback: function (options, success, response) {
            if (field.destroyed || field.isDestroyed) return;
            if (Ext.isCheckingChildNumber && Ext.isCheckingChildNumber()) {
                field.closedPeriodPending = false;
                field.closedPeriodError = "";
                field.validate();
                return;
            }
            var result;
            try { result = success ? Ext.decode(response.responseText) : null; } catch (e) { result = null; }
            if (!result || !result.success) {
                field.closedPeriodError = result && result.msg || 'ไม่สามารถตรวจสอบรอบปิดเดือน กรุณาเปิดรายการใหม่';
                field.markInvalid(field.closedPeriodError);
                Ext.Msg.alert('ตรวจสอบรอบปิดเดือนไม่สำเร็จ', field.closedPeriodError);
                return;
            }
            field.closedPeriodPending = false;
            if (result.data) {
                var parts = result.data.min_date.split('-');
                field.minText = 'ไม่สามารถเลือกวันที่นี้ เนื่องจากระบบจัดซื้อ/พัสดุปิดงวดถึงเดือน ' + result.data.closed_month + ' แล้ว กรุณาเลือกวันที่ตั้งแต่ {0}';
                field.setMinValue(new Date(Number(parts[0]), Number(parts[1])-1, Number(parts[2])));
                var explainClosedDate = function () {
                    var value = field.getValue();
                    if (value instanceof Date && value < field.minValue) {
                        Ext.Msg.alert('วันที่ตรวจรับอยู่ในงวดที่ปิดแล้ว',
                            String.format(field.minText, field.minValue.format(field.format)));
                    }
                };
                field.on('change', explainClosedDate);
                explainClosedDate();
            }
            field.validate();
        }
    });
};
