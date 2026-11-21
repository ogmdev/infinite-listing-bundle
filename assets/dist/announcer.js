export function announcement(messages, locale, loaded, total) {
    const form = new Intl.PluralRules(locale).select(loaded) === 'one' ? 'One' : 'Other';
    const template = total >= 0 ? messages[`loadedOf${form}`] : messages[`loaded${form}`];
    if (typeof template !== 'string') {
        return '';
    }
    const numbers = new Intl.NumberFormat(locale);

    return template
        .replaceAll('%loaded%', numbers.format(loaded))
        .replaceAll('%total%', numbers.format(Math.max(total, 0)));
}
