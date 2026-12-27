/**
 * A photo ready for the public site: at most `longest` pixels on its longer
 * side. The server cannot do it, as it has no image tools. Drawing it again
 * also leaves out what a phone saves inside, such as where it was taken.
 */
export async function preparePhoto(file: File, longest = 2000): Promise<File> {
    const picture = await createImageBitmap(file, {
        imageOrientation: 'from-image',
    });
    const scale = Math.min(
        1,
        longest / Math.max(picture.width, picture.height),
    );
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(picture.width * scale);
    canvas.height = Math.round(picture.height * scale);

    const context = canvas.getContext('2d');
    if (!context) throw new Error('No canvas');
    // A JPEG has no see-through parts: they would turn black.
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(picture, 0, 0, canvas.width, canvas.height);
    picture.close();

    const blob = await new Promise<Blob | null>((done) =>
        canvas.toBlob(done, 'image/jpeg', 0.88),
    );
    if (!blob) throw new Error('No picture');

    return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
}
