package in.jewelerp.shop;

import android.app.Activity;
import android.app.AlertDialog;
import android.app.KeyguardManager;
import android.content.ActivityNotFoundException;
import android.content.ClipData;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.graphics.Color;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.SystemClock;
import android.print.PdfFile;
import android.print.PrintAttributes;
import android.print.PrintManager;
import android.provider.MediaStore;
import android.util.Base64;
import android.view.View;
import android.webkit.JavascriptInterface;
import android.webkit.JsPromptResult;
import android.webkit.ValueCallback;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.Toast;
import java.io.File;
import java.io.FileOutputStream;
import java.util.ArrayList;
import java.util.UUID;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import org.json.JSONArray;
import org.json.JSONObject;

/** The app is a set of pages kept inside it (assets). This class gives them storage, sync, camera, WhatsApp and printing. */
public final class MainActivity extends Activity {
    private static final int ASK_PHOTO = 1, ASK_LOCK = 2;
    private static final long LOCK_AFTER_MS = 5 * 60 * 1000;

    private WebView web;
    private WebView printing; // kept until the print job has read it
    private Store store;
    private SharedPreferences prefs;
    private ValueCallback<Uri[]> picking;
    private File cameraFile;
    private boolean unlocked, asking;
    private long leftAt;
    private final ExecutorService net = Executors.newSingleThreadExecutor();

    @Override protected void onCreate(Bundle state) {
        super.onCreate(state);
        store = new Store(new File(getFilesDir(), "data"));
        prefs = getSharedPreferences("pc", MODE_PRIVATE);
        if (!prefs.contains("device")) prefs.edit().putString("device", UUID.randomUUID().toString()).commit();
        getWindow().setStatusBarColor(Color.parseColor("#451a03"));

        web = new WebView(this);
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setBlockNetworkLoads(true); // pages never load anything from outside; only SyncClient uses the network
        s.setAllowContentAccess(true); // picked photos
        s.setTextZoom(100);
        web.setWebViewClient(new WebViewClient() {
            @Override public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) { return true; }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override public boolean onShowFileChooser(WebView v, ValueCallback<Uri[]> cb, FileChooserParams p) { return pickPhotos(cb); }
            @Override public boolean onJsPrompt(WebView v, String u, String m, String d, JsPromptResult r) { r.cancel(); return true; }
        });
        web.addJavascriptInterface(new Bridge(), "Native");
        web.setVisibility(View.INVISIBLE);
        setContentView(web);
        web.loadUrl("file:///android_asset/index.html");
    }

    // ---- Phone lock: asked when the app opens and after 5 minutes away ----

    private boolean phoneHasLock() { return ((KeyguardManager) getSystemService(KEYGUARD_SERVICE)).isDeviceSecure(); }

    @Override protected void onResume() {
        super.onResume();
        if (unlocked && leftAt > 0 && SystemClock.elapsedRealtime() - leftAt > LOCK_AFTER_MS) unlocked = false;
        if (unlocked || !phoneHasLock()) { show(); return; }
        web.setVisibility(View.INVISIBLE);
        if (asking) return;
        asking = true;
        Intent i = ((KeyguardManager) getSystemService(KEYGUARD_SERVICE)).createConfirmDeviceCredentialIntent("JewelERP", "Unlock to open shop data");
        if (i == null) { asking = false; show(); return; }
        startActivityForResult(i, ASK_LOCK);
    }

    private void show() {
        unlocked = true;
        leftAt = 0;
        web.setVisibility(View.VISIBLE);
        js("window.onShown && window.onShown()");
    }

    @Override protected void onStop() {
        super.onStop();
        if (unlocked) leftAt = SystemClock.elapsedRealtime();
    }

    @Override protected void onDestroy() {
        net.shutdown();
        super.onDestroy();
    }

    @Override public void onBackPressed() {
        web.evaluateJavascript("window.onBack ? window.onBack() : false", r -> { if (!"true".equals(r)) moveTaskToBack(true); });
    }

    private void js(String code) { web.evaluateJavascript(code, null); }

    // ---- Photos ----

    private boolean pickPhotos(ValueCallback<Uri[]> cb) {
        if (picking != null) picking.onReceiveValue(null);
        picking = cb;
        Intent gallery = new Intent(Intent.ACTION_GET_CONTENT).addCategory(Intent.CATEGORY_OPENABLE).setType("image/*").putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true);
        cameraFile = new File(PhotoProvider.folder(this), "camera_" + System.currentTimeMillis() + ".jpg");
        Uri out = PhotoProvider.uri(cameraFile);
        Intent camera = new Intent(MediaStore.ACTION_IMAGE_CAPTURE).putExtra(MediaStore.EXTRA_OUTPUT, out)
                .addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION | Intent.FLAG_GRANT_READ_URI_PERMISSION);
        camera.setClipData(ClipData.newRawUri("", out));
        Intent chooser = Intent.createChooser(gallery, "Add design photo").putExtra(Intent.EXTRA_INITIAL_INTENTS, new Intent[] { camera });
        try {
            startActivityForResult(chooser, ASK_PHOTO);
            return true;
        } catch (ActivityNotFoundException e) {
            picking = null;
            return false;
        }
    }

    @Override protected void onActivityResult(int request, int result, Intent data) {
        super.onActivityResult(request, result, data);
        if (request == ASK_LOCK) {
            asking = false;
            if (result == RESULT_OK) show(); else finish();
        } else if (request == ASK_PHOTO && picking != null) {
            ArrayList<Uri> uris = new ArrayList<>();
            if (result == RESULT_OK) {
                if (data != null && data.getClipData() != null) {
                    for (int i = 0; i < data.getClipData().getItemCount(); i++) uris.add(data.getClipData().getItemAt(i).getUri());
                } else if (data != null && data.getData() != null) {
                    uris.add(data.getData());
                } else if (cameraFile != null && cameraFile.length() > 0) {
                    uris.add(PhotoProvider.uri(cameraFile));
                }
            }
            picking.onReceiveValue(uris.isEmpty() ? null : uris.toArray(new Uri[0]));
            picking = null;
        }
    }

    // ---- What the pages can ask for ----

    private final class Bridge {
        @JavascriptInterface public String get(String key) { return store.get(key); }
        @JavascriptInterface public boolean put(String key, String value) { return store.put(key, value); }
        @JavascriptInterface public void del(String key) { store.del(key); }
        @JavascriptInterface public String keys(String prefix) { return new JSONArray(java.util.Arrays.asList(store.keys(prefix))).toString(); }
        @JavascriptInterface public boolean paired() { return prefs.contains("secret"); }
        @JavascriptInterface public boolean hasLock() { return phoneHasLock(); }
        @JavascriptInterface public String version() { return "1.1"; }

        @JavascriptInterface public void pair(final String id, final String code, final String address) {
            net.execute(() -> {
                try {
                    String device = prefs.getString("device", "");
                    byte[] key = SyncClient.pairingKey(code, device);
                    JSONObject hello = new JSONObject().put("name", Build.MANUFACTURER + " " + Build.MODEL).put("version", version());
                    String host = address.trim().replaceAll("^https?://|[:/].*$", "");
                    String[] r = new SyncClient(SyncClient.PORT).sendAnywhere(host, "pair", device, key, hello.toString());
                    prefs.edit().putString("secret", new JSONObject(r[1]).getString("secret")).putString("host", r[0]).commit();
                    answer(id, true, "{}");
                } catch (Exception e) { fail(id, e); }
            });
        }

        @JavascriptInterface public void sync(final String id, final String json) {
            net.execute(() -> {
                try {
                    byte[] key = Base64.decode(prefs.getString("secret", ""), Base64.DEFAULT);
                    String[] r = new SyncClient(SyncClient.PORT).sendAnywhere(prefs.getString("host", ""), "sync", prefs.getString("device", ""), key, json);
                    if (!r[0].equals(prefs.getString("host", ""))) prefs.edit().putString("host", r[0]).commit();
                    answer(id, true, r[1]);
                } catch (Exception e) { fail(id, e); }
            });
        }

        @JavascriptInterface public void whatsapp(String number, String text) {
            open(new Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/" + number.replaceAll("\\D", "") + "?text=" + Uri.encode(text))));
        }

        /** Text with photos: the person picks the chat in WhatsApp (or another app). */
        @JavascriptInterface public void sharePhotos(String text, String photos) {
            try {
                JSONArray list = new JSONArray(photos);
                ArrayList<Uri> uris = new ArrayList<>();
                for (int i = 0; i < list.length(); i++) {
                    File f = new File(PhotoProvider.folder(MainActivity.this), "design_" + System.currentTimeMillis() + "_" + i + ".jpg");
                    try (FileOutputStream out = new FileOutputStream(f)) { out.write(Base64.decode(list.getString(i).replaceFirst("^data:[^,]*,", ""), Base64.DEFAULT)); }
                    uris.add(PhotoProvider.uri(f));
                }
                Intent i = new Intent(Intent.ACTION_SEND_MULTIPLE).setType("image/jpeg").putParcelableArrayListExtra(Intent.EXTRA_STREAM, uris)
                        .putExtra(Intent.EXTRA_TEXT, text).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                ClipData clip = ClipData.newRawUri("", uris.get(0));
                for (int n = 1; n < uris.size(); n++) clip.addItem(new ClipData.Item(uris.get(n)));
                i.setClipData(clip);
                open(Intent.createChooser(i, "Send design to karigar"));
            } catch (Exception e) { toast("The photos could not be shared."); }
        }

        @JavascriptInterface public void print(final String name, final String html, final boolean thermal, final int heightMm) {
            runOnUiThread(() -> {
                printing = new WebView(MainActivity.this);
                printing.getSettings().setBlockNetworkLoads(true);
                printing.setWebViewClient(new WebViewClient() {
                    private boolean sent;
                    @Override public void onPageFinished(WebView v, String url) {
                        if (sent) return;
                        sent = true;
                        PrintAttributes a = new PrintAttributes.Builder()
                                .setMediaSize(thermal ? new PrintAttributes.MediaSize("roll80", "80 mm roll", 3150, Math.max(3200, (int) (heightMm * 39.37))) : PrintAttributes.MediaSize.ISO_A5)
                                .setMinMargins(PrintAttributes.Margins.NO_MARGINS).setColorMode(PrintAttributes.COLOR_MODE_MONOCHROME).build();
                        new AlertDialog.Builder(MainActivity.this).setTitle("Print " + name)
                                .setItems(new String[] { "Choose a printing app", "Android printer / save as PDF" }, (d, which) -> {
                                    if (which == 0) printInApp(v, name, a); else printHere(v, name, a);
                                }).setNegativeButton("Cancel", null).show();
                    }
                });
                printing.loadDataWithBaseURL(null, html, "text/html", "utf-8", null);
            });
        }
    }

    private void printHere(WebView v, String name, PrintAttributes a) {
        ((PrintManager) getSystemService(Context.PRINT_SERVICE)).print(name, v.createPrintDocumentAdapter(name), a);
    }

    /** Gives the sheet as a PDF to a printing app the user picks; if the PDF can't be made, Android's own print screen opens. */
    private void printInApp(WebView v, String name, PrintAttributes a) {
        File[] old = PhotoProvider.folder(this).listFiles((dir, n) -> n.endsWith(".pdf"));
        if (old != null) for (File f : old) if (f.lastModified() < System.currentTimeMillis() - 60 * 60 * 1000) f.delete();
        final File pdf = new File(PhotoProvider.folder(this), name.replaceAll("[^A-Za-z0-9-]+", "_") + "_" + System.currentTimeMillis() + ".pdf");
        PrintAttributes full = new PrintAttributes.Builder().setMediaSize(a.getMediaSize()).setMinMargins(PrintAttributes.Margins.NO_MARGINS)
                .setColorMode(PrintAttributes.COLOR_MODE_COLOR).setResolution(new PrintAttributes.Resolution("pdf", "pdf", 600, 600)).build();
        try {
            PdfFile.save(v.createPrintDocumentAdapter(name), full, pdf, ok -> runOnUiThread(() -> {
                if (isDestroyed()) return;
                if (!ok) { printHere(v, name, a); return; }
                Uri uri = PhotoProvider.uri(pdf);
                Intent i = new Intent(Intent.ACTION_SEND).setType("application/pdf").putExtra(Intent.EXTRA_STREAM, uri).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION);
                i.setClipData(ClipData.newRawUri("", uri));
                startActivity(Intent.createChooser(i, "Print with"));
            }));
        } catch (Throwable t) { printHere(v, name, a); }
    }

    private void open(Intent i) {
        runOnUiThread(() -> {
            try { startActivity(i); } catch (ActivityNotFoundException e) { toast("WhatsApp is not installed on this phone."); }
        });
    }

    private void toast(String t) { runOnUiThread(() -> Toast.makeText(this, t, Toast.LENGTH_LONG).show()); }

    private void fail(String id, Exception e) {
        JSONObject o = new JSONObject();
        try {
            o.put("code", e instanceof SyncClient.Failure ? ((SyncClient.Failure) e).code : "app");
            o.put("message", e instanceof SyncClient.Failure ? e.getMessage() : "Something went wrong in the app. Try again.");
        } catch (org.json.JSONException ignored) { }
        answer(id, false, o.toString());
    }

    private void answer(String id, boolean ok, String json) {
        // Sent as a quoted string, so nothing in the data can run as code
        String code = "window.onNative(" + JSONObject.quote(id) + "," + ok + "," + JSONObject.quote(json) + ")";
        runOnUiThread(() -> { if (!isDestroyed()) js(code.replace("\u2028", "\\u2028").replace("\u2029", "\\u2029")); });
    }
}
