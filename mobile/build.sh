#!/bin/bash
# Builds the Android app without Gradle: aapt2 → javac → d8 → zipalign → apksigner.
# Tools and the signing key live outside git. KEEP the key: updates must be signed with the same one.
set -e
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/android"
T=C:/Users/tejas/jewel/runtime/android
JDK=$(ls -d $T/jdk/jdk-*); BT=$T/tools/android-15; AJ=$T/platform/android-35/android.jar; OUT=${OUT:-$T/build}
export JAVA_HOME="$JDK"; J="$JDK/bin"
rm -rf "$OUT"; mkdir -p "$OUT/classes" "$OUT/dex"
"$BT/aapt2.exe" compile --dir res -o "$OUT/res.zip"
"$BT/aapt2.exe" link -I "$AJ" --manifest AndroidManifest.xml -A assets -o "$OUT/app.apk" "$OUT/res.zip"
"$J/javac.exe" -nowarn -Xlint:-options -source 8 -target 8 -encoding UTF-8 -bootclasspath "$AJ;$BT/core-lambda-stubs.jar" -d "$OUT/classes" java/in/jewelerp/shop/*.java java/android/print/*.java
"$J/jar.exe" cf "$OUT/classes.jar" -C "$OUT/classes" .
"$J/java.exe" -cp "$BT/lib/d8.jar" com.android.tools.r8.D8 --release --min-api 26 --lib "$AJ" --output "$OUT/dex" "$OUT/classes.jar"
(cd "$OUT/dex" && "$J/jar.exe" uf ../app.apk classes.dex)
"$BT/zipalign.exe" -f 4 "$OUT/app.apk" "$OUT/aligned.apk"
if [ ! -f $T/key/jewelerp.jks ]; then
    mkdir -p $T/key
    head -c 24 /dev/urandom | base64 | tr -d '/+=\n' > $T/key/password.txt
    "$J/keytool.exe" -genkeypair -keystore $T/key/jewelerp.jks -storepass:file $T/key/password.txt -keypass:file $T/key/password.txt -alias jewelerp -keyalg RSA -keysize 3072 -validity 12000 -dname "CN=JewelERP"
fi
"$J/java.exe" -jar "$BT/lib/apksigner.jar" sign --ks $T/key/jewelerp.jks --ks-pass file:$T/key/password.txt --out "$OUT/jewelerp.apk" "$OUT/aligned.apk"
"$J/java.exe" -jar "$BT/lib/apksigner.jar" verify --min-sdk-version 26 "$OUT/jewelerp.apk"
ls -l "$OUT/jewelerp.apk"
