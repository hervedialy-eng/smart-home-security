#!/usr/bin/env bash
# DÉVELOPPEMENT, Mac uniquement : diffuse la webcam du Mac pour la plateforme.
#
# Docker ne peut pas lire la webcam du Mac. Ce script la diffuse en local :
#   ffmpeg (webcam)  ->  MediaMTX sur rtsp://127.0.0.1:8554/webcam-mac  ->  Frigate (Docker)
# Rien n'est ouvert sur le réseau : MediaMTX n'écoute que sur 127.0.0.1.
#
# Usage :  scripts/webcam-mac.sh            (laisser la fenêtre ouverte ; Ctrl+C pour arrêter)
#          scripts/webcam-mac.sh --list     (lister les caméras du Mac)
# Choisir une autre caméra : WEBCAM_INDEX=1 scripts/webcam-mac.sh
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
stream_path="${FRIGATE_MAC_WEBCAM_PATH:-webcam-mac}"
size="${WEBCAM_SIZE:-1280x720}"
fps="${WEBCAM_FPS:-30}"

if [ "$(uname -s)" != "Darwin" ]; then
    echo "Ce script est prévu pour macOS." >&2
    exit 1
fi

if ! command -v brew >/dev/null 2>&1; then
    echo "Homebrew est nécessaire. Installez-le depuis https://brew.sh puis relancez ce script." >&2
    exit 1
fi

for tool in ffmpeg mediamtx; do
    if ! command -v "$tool" >/dev/null 2>&1; then
        echo "Installation de $tool (une seule fois)…"
        brew install "$tool"
    fi
done

list_devices() {
    # ffmpeg écrit la liste sur la sortie d'erreur et se termine en erreur : c'est normal.
    # « || true » : avec set -euo pipefail, cet échec attendu arrêterait le script.
    { ffmpeg -hide_banner -f avfoundation -list_devices true -i "" 2>&1 || true; } \
        | sed -n '/video devices/,/audio devices/p' | { grep -E '\[[0-9]+\]' || true; } \
        | sed -E 's/.*\] (\[[0-9]+\] .*)/\1/'
}

if [ "${1:-}" = "--list" ]; then
    echo "Caméras disponibles :"
    list_devices
    exit 0
fi

# Par défaut : la caméra intégrée du Mac (« FaceTime » ou « MacBook »), sinon la première.
if [ -z "${WEBCAM_INDEX:-}" ]; then
    WEBCAM_INDEX="$(list_devices | { grep -iE 'facetime|macbook' || true; } | sed -nE '1s/^\[([0-9]+)\].*/\1/p')"
    WEBCAM_INDEX="${WEBCAM_INDEX:-0}"
fi
echo "Caméra utilisée : $(list_devices | { grep -E "^\[${WEBCAM_INDEX}\]" || echo "n° ${WEBCAM_INDEX}"; })"

# MediaMTX : RTSP en TCP sur 127.0.0.1 seulement, tous les autres serveurs coupés.
MTX_RTSPTRANSPORTS=tcp MTX_RTMP=no MTX_HLS=no MTX_WEBRTC=no MTX_SRT=no MTX_MOQ=no \
    MTX_API=no MTX_METRICS=no MTX_PPROF=no MTX_PLAYBACK=no \
    mediamtx "$root/scripts/webcam/mediamtx.yml" &
mtx_pid=$!
trap 'kill "$mtx_pid" 2>/dev/null || true' EXIT INT TERM
sleep 2

if ! kill -0 "$mtx_pid" 2>/dev/null; then
    echo "MediaMTX n'a pas démarré (le port 8554 est-il déjà utilisé ?)." >&2
    exit 1
fi

echo
echo "Webcam diffusée sur rtsp://127.0.0.1:8554/${stream_path}"
echo "Laissez cette fenêtre ouverte. Ctrl+C pour arrêter."
echo "Au premier lancement, macOS demande l'accès à la caméra pour Terminal : cliquez sur « Autoriser »."
echo

# Relance automatique si ffmpeg s'arrête (veille, caméra débranchée…).
while true; do
    ffmpeg -hide_banner -loglevel warning \
        -f avfoundation -framerate "$fps" -video_size "$size" -i "${WEBCAM_INDEX}:none" \
        -c:v libx264 -pix_fmt yuv420p -preset veryfast -tune zerolatency -g "$fps" -b:v 2M \
        -f rtsp -rtsp_transport tcp "rtsp://127.0.0.1:8554/${stream_path}" || true
    echo "La diffusion s'est arrêtée, nouvelle tentative dans 3 secondes (Ctrl+C pour quitter)…"
    echo "Si cela se répète : vérifiez l'autorisation Caméra de Terminal (Réglages Système >"
    echo "Confidentialité et sécurité > Caméra), ou essayez : WEBCAM_FPS=15 WEBCAM_SIZE=640x480 scripts/webcam-mac.sh"
    sleep 3
done
