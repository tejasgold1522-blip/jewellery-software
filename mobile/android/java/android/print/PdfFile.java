package android.print;

import android.os.CancellationSignal;
import android.os.ParcelFileDescriptor;
import java.io.File;

/** Saves a print document as a PDF file. It sits in this package because Android keeps the two callback constructors package-private. */
public final class PdfFile {
    public interface Done { void saved(boolean ok); }

    public static void save(final PrintDocumentAdapter doc, PrintAttributes a, final File to, final Done done) {
        doc.onStart();
        doc.onLayout(null, a, new CancellationSignal(), new PrintDocumentAdapter.LayoutResultCallback() {
            @Override public void onLayoutFinished(PrintDocumentInfo info, boolean changed) {
                final ParcelFileDescriptor out;
                try {
                    out = ParcelFileDescriptor.open(to, ParcelFileDescriptor.MODE_CREATE | ParcelFileDescriptor.MODE_TRUNCATE | ParcelFileDescriptor.MODE_READ_WRITE);
                } catch (Exception e) { done.saved(false); return; }
                doc.onWrite(new PageRange[] { PageRange.ALL_PAGES }, out, new CancellationSignal(), new PrintDocumentAdapter.WriteResultCallback() {
                    @Override public void onWriteFinished(PageRange[] pages) { end(pages != null && pages.length > 0); }
                    @Override public void onWriteFailed(CharSequence error) { end(false); }
                    @Override public void onWriteCancelled() { end(false); }
                    private void end(boolean ok) {
                        try { out.close(); } catch (Exception ignored) { }
                        doc.onFinish();
                        done.saved(ok && to.length() > 0);
                    }
                });
            }
            @Override public void onLayoutFailed(CharSequence error) { done.saved(false); }
            @Override public void onLayoutCancelled() { done.saved(false); }
        }, null);
    }
}
