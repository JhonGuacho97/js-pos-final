import apiConfig from "../config/apiConfig";

const blobUrlLifetime = 60000;

/** Nombre que manda el servidor en Content-Disposition (con tildes si las hay). */
const filenameFrom = (headers, fallbackName) => {
    const disposition = headers?.["content-disposition"] || "";
    const encoded = disposition.match(/filename\*=UTF-8''([^;]+)/i);
    if (encoded) {
        try {
            return decodeURIComponent(encoded[1]);
        } catch (e) {
            // Se usa el nombre simple de abajo.
        }
    }
    const plain = disposition.match(/filename="?([^";]+)"?/i);
    return plain?.[1] || fallbackName;
};

/** Con responseType blob el error también llega como blob: se lee su mensaje. */
export const blobErrorMessage = async (error, fallback) => {
    const data = error?.response?.data;
    if (data instanceof Blob) {
        try {
            return JSON.parse(await data.text())?.message || fallback;
        } catch (e) {
            return fallback;
        }
    }
    return data?.message || fallback;
};

const saveBlob = (url, filename) => {
    const link = document.createElement("a");
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
};

const isTouchDevice = () => window.matchMedia?.("(pointer: coarse)")?.matches;

/**
 * Pestaña con el visor del navegador y un botón «Descargar» que guarda el
 * archivo con su nombre real (el visor solo conoce la dirección temporal).
 */
const renderViewer = (preview, url, filename) => {
    const doc = preview.document;
    doc.head.innerHTML = `<meta charset="utf-8"><title></title><style>
        html, body { margin: 0; height: 100%; background: #525659; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
        body { display: flex; flex-direction: column; }
        .bar { display: flex; align-items: center; gap: 12px; padding: 8px 16px; background: #fff; border-bottom: 1px solid #e2e2e2; }
        .name { flex: 1; font-size: 14px; font-weight: 600; color: #222; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .download { padding: 7px 14px; border-radius: 6px; background: #0d6efd; color: #fff; font-size: 13px; font-weight: 600; text-decoration: none; }
        .download:hover { background: #0b5ed7; }
        iframe { flex: 1; width: 100%; border: 0; }
    </style>`;
    doc.title = filename;
    doc.body.innerHTML = "";

    const bar = doc.createElement("div");
    bar.className = "bar";
    const name = doc.createElement("span");
    name.className = "name";
    name.textContent = filename;
    const download = doc.createElement("a");
    download.className = "download";
    download.href = url;
    download.download = filename;
    download.textContent = "Descargar";
    bar.append(name, download);

    const frame = doc.createElement("iframe");
    frame.src = url;
    frame.title = filename;
    doc.body.append(bar, frame);
};

/**
 * Abre un PDF que pide sesión (el servidor lo entrega directo, sin dejarlo
 * guardado en una carpeta pública).
 */
export const openProtectedPdf = async (path, { onError, fallbackName = "documento.pdf" } = {}) => {
    // Se abre de inmediato para que el navegador no lo bloquee como popup
    // cuando termine la petición autenticada.
    const preview = window.open("", "_blank");
    if (preview) {
        preview.opener = null;
        preview.document.title = "Cargando documento...";
        preview.document.body.innerHTML = "<p style='font-family:sans-serif;padding:24px'>Cargando documento...</p>";
    }

    try {
        const response = await apiConfig.get(path, { responseType: "blob" });
        const filename = filenameFrom(response.headers, fallbackName);
        const url = URL.createObjectURL(response.data);

        if (preview && !preview.closed && !isTouchDevice() && navigator.pdfViewerEnabled !== false) {
            renderViewer(preview, url, filename);
            // La dirección temporal vive mientras la pestaña siga abierta.
            const watcher = window.setInterval(() => {
                if (preview.closed) {
                    window.clearInterval(watcher);
                    URL.revokeObjectURL(url);
                }
            }, 10000);
            return;
        }

        if (preview && navigator.pdfViewerEnabled !== false) {
            preview.location.replace(url);
        } else {
            // Sin visor de PDF (Android, por ejemplo): se descarga con su nombre.
            preview?.close();
            saveBlob(url, filename);
        }
        window.setTimeout(() => URL.revokeObjectURL(url), blobUrlLifetime);
    } catch (error) {
        preview?.close();
        const message = await blobErrorMessage(error, "No se pudo abrir el documento.");
        if (onError) {
            onError(message);
        } else {
            window.alert(message);
        }
    }
};

/** Descarga un archivo que pide sesión (Excel, XML...) con el nombre que manda el servidor. */
export const downloadProtectedFile = async (path, fallbackName, { onError } = {}) => {
    try {
        const response = await apiConfig.get(path, { responseType: "blob" });
        const url = URL.createObjectURL(response.data);
        saveBlob(url, filenameFrom(response.headers, fallbackName));
        window.setTimeout(() => URL.revokeObjectURL(url), blobUrlLifetime);
        return true;
    } catch (error) {
        const message = await blobErrorMessage(error, "No se pudo descargar el archivo.");
        if (onError) {
            onError(message);
        } else {
            window.alert(message);
        }
        return false;
    }
};
