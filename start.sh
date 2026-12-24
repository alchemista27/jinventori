#!/bin/bash

# Tangkap sinyal interrupt (Ctrl+C) untuk mematikan semua background jobs
trap 'echo -e "\nMematikan server..."; kill 0' SIGINT

echo "==============================================="
echo "       Memulai JInventori (Dev Server)         "
echo "==============================================="

echo "[1/2] Menjalankan Backend (CodeIgniter 4) di port 8080..."
cd backend && php spark serve --port 8080 &

echo "[2/2] Menjalankan Frontend (Vue 3 + Vite) di port 5173..."
cd frontend && npm run dev &

# Tunggu hingga user menekan Ctrl+C
wait
