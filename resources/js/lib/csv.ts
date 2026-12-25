type Cell = string | number | boolean | null | undefined;

/**
 * Download rows as a CSV that Excel opens correctly.
 *
 * Text starting with = + - @ would run as a formula in Excel, and some of these
 * values were typed by the public, so it is prefixed to stay plain text.
 */
export function downloadCsv(filename: string, rows: Cell[][]) {
    const cell = (value: Cell) => {
        const raw = value === null || value === undefined ? '' : String(value);
        const text = /^[=+\-@\t\r]/.test(raw) ? `'${raw}` : raw;

        return /[",\r\n]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
    };

    // Excel reads the file as ANSI without the byte order mark.
    const csv =
        '\uFEFF' + rows.map((row) => row.map(cell).join(',')).join('\r\n');
    const url = URL.createObjectURL(
        new Blob([csv], { type: 'text/csv;charset=utf-8' }),
    );
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.click();
    URL.revokeObjectURL(url);
}
