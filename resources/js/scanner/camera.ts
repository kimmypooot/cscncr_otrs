import jsQR from 'jsqr';

/** Newer browsers read QR codes themselves; TypeScript does not know it yet. */
interface Detector {
    detect(source: HTMLVideoElement): Promise<{ rawValue: string }[]>;
}
interface DetectorClass {
    new (options: { formats: string[] }): Detector;
    getSupportedFormats(): Promise<string[]>;
}
type Light = { torch?: boolean };

/** A phone held still shows the same code many times a second. */
const REPEAT_MS = 2500;

export const cameraSupported = () =>
    window.isSecureContext && !!navigator.mediaDevices?.getUserMedia;

/** The camera and the QR reader. Reads ten times a second, which spares the battery. */
export class Camera {
    private stream: MediaStream | null = null;
    private detector: Detector | null = null;
    private canvas = document.createElement('canvas');
    private timer: ReturnType<typeof setTimeout> | undefined;
    private stopped = false;
    private last = { text: '', at: 0 };

    constructor(
        private video: HTMLVideoElement,
        private onRead: (text: string) => void,
    ) {}

    async start() {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
            audio: false,
        });
        this.stream = stream;
        // Stopped while the phone was still asking for permission.
        if (this.stopped) return this.stop();

        this.video.srcObject = stream;
        await this.video.play();
        this.detector = await this.native();
        this.next();
    }

    stop() {
        this.stopped = true;
        clearTimeout(this.timer);
        this.stream?.getTracks().forEach((track) => track.stop());
        this.video.srcObject = null;
    }

    private track() {
        return this.stream?.getVideoTracks()[0];
    }

    hasLight() {
        return !!(this.track()?.getCapabilities?.() as Light | undefined)
            ?.torch;
    }

    async light(on: boolean) {
        await this.track()?.applyConstraints({
            advanced: [{ torch: on } as MediaTrackConstraintSet],
        });
    }

    private async native(): Promise<Detector | null> {
        const Native = (window as { BarcodeDetector?: DetectorClass })
            .BarcodeDetector;
        try {
            return Native &&
                (await Native.getSupportedFormats()).includes('qr_code')
                ? new Native({ formats: ['qr_code'] })
                : null;
        } catch {
            return null;
        }
    }

    private next() {
        if (this.stopped) return;
        this.timer = setTimeout(async () => {
            const text = await this.look();
            const now = Date.now();
            if (
                text &&
                !this.stopped &&
                (text !== this.last.text || now - this.last.at > REPEAT_MS)
            ) {
                this.onRead(text);
            }
            if (text) this.last = { text, at: now };
            this.next();
        }, 100);
    }

    private async look(): Promise<string | null> {
        if (this.video.readyState < 2) return null;
        if (this.detector) {
            try {
                return (
                    (await this.detector.detect(this.video))[0]?.rawValue ??
                    null
                );
            } catch {
                // Some phones offer a reader that does not work.
                this.detector = null;
            }
        }

        const { videoWidth, videoHeight } = this.video;
        const scale = Math.min(1, 640 / Math.max(videoWidth, videoHeight));
        const width = (this.canvas.width = Math.round(videoWidth * scale));
        const height = (this.canvas.height = Math.round(videoHeight * scale));
        const context = this.canvas.getContext('2d', {
            willReadFrequently: true,
        });
        if (!context || !width || !height) return null;
        context.drawImage(this.video, 0, 0, width, height);

        return (
            jsQR(
                context.getImageData(0, 0, width, height).data,
                width,
                height,
                { inversionAttempts: 'dontInvert' },
            )?.data ?? null
        );
    }
}

/** One for all scans: iPhones allow only a few. */
let audio: AudioContext | undefined;

/** The helper is looking at the person, not the screen: high for present, low for a problem. */
export function signal(good: boolean) {
    navigator.vibrate?.(good ? 40 : [60, 60, 60]);
    try {
        audio ??= new AudioContext();
        void audio.resume();
        const tone = audio.createOscillator();
        const volume = audio.createGain();
        tone.frequency.value = good ? 880 : 300;
        volume.gain.value = 0.08;
        tone.connect(volume).connect(audio.destination);
        tone.start();
        tone.stop(audio.currentTime + (good ? 0.12 : 0.3));
    } catch {
        // No sound is not a reason to stop scanning.
    }
}
