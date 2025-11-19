import axios from 'axios';

// Ganti URL ini jika backend sudah di-hosting
const BASE_URL = 'http://localhost:8000'; 

const api = axios.create({
    baseURL: `${BASE_URL}/api`,
    headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
    },
    withCredentials: true, // PENTING: Agar cookie/session login terbawa
});

// Interceptor: Jika token ada di localStorage (opsional, jika pakai token Bearer)
api.interceptors.request.use((config) => {
    const token = localStorage.getItem('token');
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});

export default api;