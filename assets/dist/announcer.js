export function announcement(messages, locale, loaded, total) {
    const message = total >= 0 ? messages.loadedOf : messages.loaded;
    if (!message) {
        return '';
    }
    const plural = new Intl.PluralRules(locale);
    const category = plural.select(loaded);
    const counts = Object.keys(message.formOfCount);
    const count = counts.find((candidate) => plural.select(Number(candidate)) === category) ?? counts.at(-1);
    const template = message.forms[message.formOfCount[count]];
    if (typeof template !== 'string') {
        return '';
    }
    const numbers = new Intl.NumberFormat(locale);

    return template
        .replaceAll('%loaded%', numbers.format(loaded))
        .replaceAll('%total%', numbers.format(Math.max(total, 0)));
}
