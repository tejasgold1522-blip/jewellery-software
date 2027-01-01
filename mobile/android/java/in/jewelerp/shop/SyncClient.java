package in.jewelerp.shop;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.Inet4Address;
import java.net.InetAddress;
import java.net.InetSocketAddress;
import java.net.InterfaceAddress;
import java.net.NetworkInterface;
import java.net.Socket;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.security.SecureRandom;
import java.util.ArrayList;
import java.util.Base64;
import java.util.Collections;
import java.util.List;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;
import java.util.concurrent.TimeUnit;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import javax.crypto.Cipher;
import javax.crypto.SecretKeyFactory;
import javax.crypto.spec.GCMParameterSpec;
import javax.crypto.spec.PBEKeySpec;
import javax.crypto.spec.SecretKeySpec;

/** Talks to the shop PC. Everything is AES-256-GCM encrypted. Plain Java, so it can be tested without a phone. */
public final class SyncClient {
    public static final int PORT = 8010;

    /** code: offline (no PC answered), refused (PC said no), server (PC had a problem). */
    public static final class Failure extends Exception {
        public final String code;
        Failure(String code, String message) { super(message); this.code = code; }
    }

    private final int port;

    public SyncClient(int port) { this.port = port; }

    public static byte[] pairingKey(String code, String device) throws Exception {
        String clean = code.toUpperCase(java.util.Locale.ROOT).replaceAll("[^A-Z0-9]", "");
        PBEKeySpec spec = new PBEKeySpec(clean.toCharArray(), ("jewelerp-pair:" + device).getBytes(StandardCharsets.UTF_8), 100000, 256);
        return SecretKeyFactory.getInstance("PBKDF2WithHmacSHA256").generateSecret(spec).getEncoded();
    }

    /** Returns the PC's reply (JSON text). */
    public String send(String host, String action, String device, byte[] key, String json) throws Failure {
        try {
            byte[] iv = new byte[12];
            new SecureRandom().nextBytes(iv);
            String iv64 = Base64.getEncoder().encodeToString(iv);
            byte[] ct = crypt(Cipher.ENCRYPT_MODE, key, iv, action + "|>|" + device, json.getBytes(StandardCharsets.UTF_8));
            String body = "{\"d\":\"" + device + "\",\"iv\":\"" + iv64 + "\",\"ct\":\"" + Base64.getEncoder().encodeToString(ct) + "\"}";
            String reply = post(host, "/phone/" + action, body);
            return new String(crypt(Cipher.DECRYPT_MODE, key, Base64.getDecoder().decode(field(reply, "iv")), action + "|<|" + device + "|" + iv64,
                    Base64.getDecoder().decode(field(reply, "ct"))), StandardCharsets.UTF_8);
        } catch (Failure e) {
            throw e;
        } catch (IOException e) {
            throw new Failure("offline", "The shop PC did not answer.");
        } catch (Exception e) {
            // Something answered, but not our PC: its reply can't be opened with our key
            throw new Failure("refused", "This is not the paired PC.");
        }
    }

    private static byte[] crypt(int mode, byte[] key, byte[] iv, String context, byte[] data) throws Exception {
        Cipher c = Cipher.getInstance("AES/GCM/NoPadding");
        c.init(mode, new SecretKeySpec(key, "AES"), new GCMParameterSpec(128, iv));
        c.updateAAD(context.getBytes(StandardCharsets.UTF_8));
        return c.doFinal(data);
    }

    private static String field(String json, String name) throws Exception {
        Matcher m = Pattern.compile("\"" + name + "\"\\s*:\\s*\"([^\"]*)\"").matcher(json);
        if (!m.find()) throw new Exception("No " + name);
        return m.group(1).replace("\\/", "/");
    }

    private String post(String host, String path, String body) throws IOException, Failure {
        HttpURLConnection c = (HttpURLConnection) new URL("http", host, port, path).openConnection();
        try {
            c.setConnectTimeout(2500);
            c.setReadTimeout(90000);
            c.setInstanceFollowRedirects(false);
            c.setRequestMethod("POST");
            c.setDoOutput(true);
            c.setRequestProperty("Content-Type", "application/json");
            c.setRequestProperty("Accept", "application/json");
            byte[] bytes = body.getBytes(StandardCharsets.UTF_8);
            c.setFixedLengthStreamingMode(bytes.length);
            try (OutputStream out = c.getOutputStream()) { out.write(bytes); }
            int status = c.getResponseCode();
            if (status == 403 || status == 404 || status == 400) throw new Failure("refused", "The PC did not accept this phone.");
            if (status != 200) throw new Failure("server", status == 429 ? "Too many tries. Wait a minute." : "The PC had a problem (" + status + "). Try again.");
            try (InputStream in = c.getInputStream()) {
                ByteArrayOutputStream buf = new ByteArrayOutputStream();
                byte[] b = new byte[16384];
                for (int n; (n = in.read(b)) > 0; ) buf.write(b, 0, n);
                return new String(buf.toByteArray(), StandardCharsets.UTF_8);
            }
        } finally {
            c.disconnect();
        }
    }

    /** Devices on the same Wi-Fi that answer on our port (the PC's address can change). */
    public List<String> find() {
        final List<String> found = Collections.synchronizedList(new ArrayList<String>());
        ExecutorService pool = Executors.newFixedThreadPool(48);
        try {
            for (NetworkInterface ni : Collections.list(NetworkInterface.getNetworkInterfaces())) {
                if (!ni.isUp() || ni.isLoopback()) continue;
                for (InterfaceAddress a : ni.getInterfaceAddresses()) {
                    InetAddress ip = a.getAddress();
                    if (!(ip instanceof Inet4Address) || !ip.isSiteLocalAddress()) continue;
                    byte[] p = ip.getAddress();
                    for (int i = 1; i < 255; i++) {
                        final String host = (p[0] & 255) + "." + (p[1] & 255) + "." + (p[2] & 255) + "." + i;
                        pool.execute(new Runnable() {
                            @Override public void run() {
                                try (Socket s = new Socket()) {
                                    s.connect(new InetSocketAddress(host, port), 700);
                                    found.add(host);
                                } catch (IOException ignored) { }
                            }
                        });
                    }
                }
            }
        } catch (IOException ignored) { }
        pool.shutdown();
        try { pool.awaitTermination(12, TimeUnit.SECONDS); } catch (InterruptedException e) { Thread.currentThread().interrupt(); }
        pool.shutdownNow();
        return new ArrayList<>(found);
    }

    /** Tries the known address first, then looks for the PC on the Wi-Fi. Returns {host, reply}. */
    public String[] sendAnywhere(String known, String action, String device, byte[] key, String json) throws Failure {
        Failure last = null;
        if (known != null && !known.isEmpty()) {
            try {
                return new String[] { known, send(known, action, device, key, json) };
            } catch (Failure e) {
                if (e.code.equals("server")) throw e;
                last = e;
            }
        }
        for (String host : find()) {
            if (host.equals(known)) continue;
            try {
                return new String[] { host, send(host, action, device, key, json) };
            } catch (Failure e) {
                if (last == null || !e.code.equals("offline")) last = e;
            }
        }
        throw last != null ? last : new Failure("offline", "The shop PC was not found on this Wi-Fi.");
    }
}
