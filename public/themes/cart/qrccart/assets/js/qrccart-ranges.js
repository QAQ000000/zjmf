$('.configoption_range').each(function () {
    const range = $(this);
    const allowed = range.data('sub') || [];
    const min = Number(range.attr('min'));
    const max = Number(range.attr('max'));
    const width = range.width() / (max - min);
    for (let value = min; value < max; value++) {
        const selectable = allowed.some(option => value >= Number(option.qty_minimum) && value <= Number(option.qty_maximum));
        if (!selectable) {
            range.after($('<span>').addClass('range_none').attr('title', value)
                .css({width: width + 'px', left: width * (value - min) + 'px'}));
        }
    }
});
