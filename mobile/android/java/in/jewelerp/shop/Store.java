package in.jewelerp.shop;

import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.StandardCopyOption;
import java.util.Arrays;

/** Small key → text store in the app's private folder. A value is fully written to storage before it replaces the old one. */
final class Store {
    private final File dir;

    Store(File dir) {
        this.dir = dir;
        dir.mkdirs();
    }

    private File file(String key) {
        if (!key.matches("[A-Za-z0-9_-]{1,80}")) throw new IllegalArgumentException("key");
        return new File(dir, key + ".json");
    }

    synchronized String get(String key) {
        File f = file(key);
        try {
            return f.exists() ? new String(Files.readAllBytes(f.toPath()), StandardCharsets.UTF_8) : null;
        } catch (IOException e) {
            return null;
        }
    }

    synchronized boolean put(String key, String value) {
        File f = file(key), tmp = new File(dir, key + ".tmp");
        try {
            try (FileOutputStream out = new FileOutputStream(tmp)) {
                out.write(value.getBytes(StandardCharsets.UTF_8));
                out.getFD().sync();
            }
            Files.move(tmp.toPath(), f.toPath(), StandardCopyOption.ATOMIC_MOVE, StandardCopyOption.REPLACE_EXISTING);
            return true;
        } catch (IOException e) {
            tmp.delete();
            return false;
        }
    }

    synchronized void del(String key) { file(key).delete(); }

    synchronized String[] keys(String prefix) {
        String[] names = dir.list((d, n) -> n.startsWith(prefix) && n.endsWith(".json"));
        if (names == null) return new String[0];
        Arrays.sort(names);
        for (int i = 0; i < names.length; i++) names[i] = names[i].substring(0, names[i].length() - 5);
        return names;
    }
}
