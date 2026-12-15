const wordByteLimit = 15 * 1024 * 1024;
const wordImageLimit = 20;

export async function readWord(file, validateImage) {
    if (!file.name.toLowerCase().endsWith('.docx') || !file.size || file.size > wordByteLimit) {
        throw new Error('Choose a Word .docx file no larger than 15 MiB.');
    }

    const { default: mammoth } = await import('mammoth/mammoth.browser.js');
    const embeddedImages = new Map();
    const result = await mammoth.convertToHtml({ arrayBuffer: await file.arrayBuffer() }, {
        externalFileAccess: false,
        styleMap: ['u => u'],
        convertImage: mammoth.images.imgElement(async image => {
            if (embeddedImages.size >= wordImageLimit) throw new Error('Too many embedded images.');

            const name = `word-image-${embeddedImages.size + 1}`;
            const file = new File([await image.readAsArrayBuffer()], name, { type: image.contentType });
            validateImage(file);
            const src = '/__trip_word_image/' + name;
            embeddedImages.set(src, file);

            return { src };
        }),
    });

    if (result.messages.some(message => message.type === 'error')) {
        throw new Error('Word import failed. Use up to 20 embedded JPEG, PNG or WebP images, each no larger than 5 MiB.');
    }

    return { html: result.value, embeddedImages };
}
