$('.configoption_range').each(function () {
    let sub = $(this).data('sub');
    let max = parseFloat($(this).attr('max'));
    let min = parseFloat($(this).attr('min'));
    let inputWidth = parseFloat($(this).width());
    let oneWidth = inputWidth / (max - min);
    let keyArr = [];
    sub.map((item) => {
        let itemMin = parseFloat(item.qty_minimum);
        let itemMax = parseFloat(item.qty_maximum);
        keyArr.push(itemMin);
        for (var i = itemMin; i < itemMax; i++) {
            keyArr.push(i);
        }
        keyArr.push(itemMax);
    });
    keyArr = Array.from(new Set(keyArr));
    for (var t = min; t < max; t++) {
        if (keyArr.indexOf(t) == -1) {
            $(this).after(
                '<span class="range_none" title="' +
                    t +
                    '" style="width: ' +
                    oneWidth +
                    'px; left: ' +
                    oneWidth * (t - min) +
                    'px "></span>',
            );
        }
    }
});
