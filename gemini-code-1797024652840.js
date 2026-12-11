(function () {
    function val(id) {
        var e = document.getElementById(id);
        return e ? e.value : '';
    }

    function checked(id) {
        var e = document.getElementById(id);
        return !!(e && e.checked);
    }

    window.column_to_delimited = function (input, character, options) {
        options = options || {};
        var prefix_item = options.prefixItem !== undefined ? options.prefixItem : val('prefix-item');
        var suffix_item = options.suffixItem !== undefined ? options.suffixItem : val('suffix-item');
        var prefix_result = options.prefixResult !== undefined ? options.prefixResult : val('prefix-result');
        var suffix_result = options.suffixResult !== undefined ? options.suffixResult : val('suffix-result');
        var collapseDuplicateDelimiters = options.collapseDuplicateDelimiters !== undefined
            ? options.collapseDuplicateDelimiters
            : checked('collapse-duplicate-delimiters');

        // Normalize CRLF, CR, vertical tab, form feed, NEL, and Unicode line/paragraph separators to \n.
        input = (input || '').replace(/\r\n|[\r\v\f\u0085\u2028\u2029]/g, '\n');
        input = input.replace(/^[^\S\n]+|[^\S\n]+$/gm, '');

        if (collapseDuplicateDelimiters) {
            input = input.replace(/\n+/g, '\n');
        }

        var joiner = suffix_item + character + prefix_item;
        var middle = input.split('\n').join(joiner).trim();
        var result = prefix_result + prefix_item + middle + suffix_item + suffix_result;

        if (character && character.length > 0) {
            while (result.trim().substr(result.length - 1) === character) {
                result = result.slice(0, -1);
            }
            while (result.trim().charAt(0) === character) {
                result = result.substring(1);
            }
        }

        return result;
    };

    window.convert = function (input, delimiter, options) {
        var delim = delimiter !== undefined ? delimiter : val('delimiter');
        return window.column_to_delimited(input, delim, options);
    };
})();