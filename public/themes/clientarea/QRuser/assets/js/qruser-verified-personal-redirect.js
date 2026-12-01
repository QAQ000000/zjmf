$('input[type=radio][name=card_type]').change(function () {
    if (this.value == '2') {
        location.replace('verified?action=personal&step=info&type=other');
    }
});
