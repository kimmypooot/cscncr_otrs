/** Text typed in a box, as its lines or its paragraphs. Blank ones are left out. */
const parts = (text: string, by: RegExp) =>
    text
        .split(by)
        .map((part) => part.trim())
        .filter(Boolean);

export const lines = (text: string) => parts(text, /\n/);
export const paragraphs = (text: string) => parts(text, /\n\s*\n/);
