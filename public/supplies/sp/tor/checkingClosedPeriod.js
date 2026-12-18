Ext.checkingClosedDateText = function (iso) {
    if (!iso) return "-";
    var parts = iso.split("-");
    return parts[2] + "-" + parts[1] + "-" + (Number(parts[0]) + 543);
};
Ext.updateCheckingClosedPeriodSummary = function (field) {
    var button = Ext.getCmp("checkingClosedPeriodButton");
    var summary = Ext.getCmp("checkingClosedPeriodSummary");
    var boundary = field.closedPeriodBoundary;
    if (button) {
        var text = field.closedPeriodLoading ? "กำลังอ่านรอบปิด..." :
            field.closedPeriodError ? "ตรวจสอบรอบปิดไม่สำเร็จ" :
            boundary ? "ปิดถึง " + Ext.checkingClosedDateText(boundary.closed_date) : "ยังไม่มีรอบปิด";
        button.setText(text + ' <span style="color:red;font-size:10px;font-weight:bold;">new</span>');
        if (button.ownerCt && button.ownerCt.rendered) button.ownerCt.doLayout();
    }
    if (summary && summary.rendered) {
        var text = field.closedPeriodLoading ? "" : field.closedPeriodError ? field.closedPeriodError :
            boundary ? "รับใหม่ ≥ " + Ext.checkingClosedDateText(boundary.min_date) : "ไม่พบรอบปิดเดือน/ปี";
        summary.update('<span style="font-size:11px;color:' + (field.closedPeriodError ? '#b42318' : '#16634a') + ';">' +
            Ext.util.Format.htmlEncode(text) + '</span>');
    }
};
Ext.loadCheckingClosedPeriod = function (field, callback) {
    if (!field || field.destroyed) return;
    var issued = !!String(field.existingCheckingCode || "").replace(/^\s+|\s+$/g, "");
    var requestId = (field.closedPeriodRequestId || 0) + 1;
    field.closedPeriodRequestId = requestId;
    field.closedPeriodLoading = true;
    field.closedPeriodPending = !issued;
    field.closedPeriodError = "กำลังตรวจสอบรอบปิดเดือน/ปี กรุณารอสักครู่";
    field.setMinValue(null);
    Ext.updateCheckingClosedPeriodSummary(field);
    var finish = function (result) {
        if (field.destroyed || field.closedPeriodRequestId !== requestId) return;
        field.closedPeriodLoading = false;
        field.closedPeriodBoundary = result.success ? result.data : null;
        field.closedPeriods = result.success ? result.periods || [] : [];
        field.closedPeriodError = result.success ? "" : result.msg || "ไม่สามารถอ่านรอบปิดเดือน/ปี กรุณาลองใหม่";
        field.closedPeriodPending = !issued && !result.success;
        if (!issued && result.success && result.data) {
            var parts = result.data.min_date.split("-");
            field.setMinValue(new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2])));
            field.minText = "วันที่ตรวจรับต้องหลังวันปิด " + Ext.checkingClosedDateText(result.data.closed_date) +
                " (ตั้งแต่ " + Ext.checkingClosedDateText(result.data.min_date) + ")";
        }
        field.validate();
        Ext.updateCheckingClosedPeriodSummary(field);
        if (typeof callback === "function") callback();
    };
    Ext.Ajax.request({
        url: "tor/api/checkingClosedPeriod.php",
        method: "GET",
        params: {_dc: new Date().getTime()},
        success: function (response) {
            var result;
            try { result = Ext.decode(response.responseText); } catch (error) { result = {success:false}; }
            finish(result || {success:false});
        },
        failure: function () { finish({success:false}); }
    });
};
Ext.showCheckingClosedPeriods = function () {
    var field = Ext.getCmp("d_checking_dateID");
    if (!field) return;
    if (field.closedPeriodLoading) return Ext.Msg.alert("รอบปิดเดือน/ปี", "กำลังอ่านข้อมูล กรุณารอสักครู่");
    var encode = Ext.util.Format.htmlEncode;
    var boundary = field.closedPeriodBoundary;
    var html = '<div style="font:13px Tahoma;line-height:1.8;padding:16px;color:#24364b;">';
    if (field.closedPeriodError) {
        html += '<p style="color:#b42318;">' + encode(field.closedPeriodError) + '</p>';
    } else if (boundary) {
        html += '<p style="padding:10px;background:#fff5e6;border-left:4px solid #d79b34;">ปิดเดือน/ปีล่าสุด <b>' +
            encode(boundary.closed_month) + '</b> ห้ามตรวจรับใหม่ถึง <b>' + Ext.checkingClosedDateText(boundary.closed_date) +
            '</b><br>วันที่ตรวจรับใหม่ต้องตั้งแต่ <b style="color:#16634a;">' + Ext.checkingClosedDateText(boundary.min_date) + '</b> เป็นต้นไป</p>';
        html += '<table style="width:100%;border-collapse:collapse;" border="1" cellpadding="8"><tr style="background:#e8eff9;"><th>เดือน/ปีที่ปิด</th><th>ปิดถึงวันที่</th><th>ตรวจรับใหม่ได้ตั้งแต่</th></tr>';
        Ext.each(field.closedPeriods || [], function (period) {
            html += '<tr><td>' + encode(period.closed_month) + '</td><td>' + Ext.checkingClosedDateText(period.closed_date) +
                '</td><td>' + Ext.checkingClosedDateText(period.min_date) + '</td></tr>';
        });
        html += '</table><p style="color:#64748b;font-size:11px;">แสดงไม่เกิน 12 รอบปิดล่าสุดถึงเดือนปัจจุบัน ไม่นับงวดปิดล่วงหน้าในเดือนอนาคต</p>';
    } else html += '<p>ยังไม่พบรอบปิดเดือน/ปีของระบบนี้</p>';
    html += '<p>ข้อมูลรอบปิดอ้างอิงเฉพาะระบบที่กำลังใช้งาน ตรวจซ้ำเมื่อบันทึกตรวจรับใหม่ การแก้ไขรายการที่ออกเลขตรวจรับแล้วใช้เงื่อนไขเดิม</p></div>';
    var viewport = Ext.getBody().getViewSize();
    var win = new Ext.Window({
        title: 'ปิดเดือน/ปีล่าสุด <span style="color:red;">new</span>',
        width: Math.min(680, viewport.width - 24), height: Math.min(560, viewport.height - 32),
        modal: true, layout: "fit",
        items: [{xtype:"panel", border:false, autoScroll:true, html:html}],
        buttons: [
            {text:"รีเฟรชข้อมูล", handler:function () {
                win.close();
                Ext.loadCheckingClosedPeriod(field, Ext.showCheckingClosedPeriods);
            }},
            {text:"ปิด", handler:function () { win.close(); }}
        ]
    });
    win.show();
};
