import api from "@/lib/api"; // Pastikan file api.ts yang kita buat sebelumnya ada
import { useNavigate } from "react-router-dom"; // Untuk pindah halaman
import React, { useState } from 'react';

// Import untuk UI (menggunakan alias)
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Checkbox } from '@/components/ui/checkbox';
import { Alert, AlertDescription } from '@/components/ui/alert';import { Eye, EyeOff, Building, Users, AlertCircle, Mail, Info, Shield, ClipboardCheck, Package, Wrench, UserCircle } from 'lucide-react';
import { toast } from "sonner";
import { motion, AnimatePresence } from 'motion/react';

// Import untuk storage (menggunakan alias)
import { getUsers, setCurrentUser, addAuditLog, setRememberToken } from '@/lib/storage';
import type { User } from '@/types';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';

interface LoginPageProps {
  onLogin: (user: User) => void;
}

export const LoginPage: React.FC<LoginPageProps> = ({ onLogin }) => {
  const navigate = useNavigate();
  const [formData, setFormData] = useState({
    login: '',
    password: '',
    rememberMe: false,
  });
  const [showPassword, setShowPassword] = useState(false);
  const [showForgotPassword, setShowForgotPassword] = useState(false);
  const [forgotPasswordEmail, setForgotPasswordEmail] = useState('');
  const [resetSuccess, setResetSuccess] = useState(false);
  const [error, setError] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [showDemoAccounts, setShowDemoAccounts] = useState(false);

  const handleInputChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const { name, value } = e.target;
    setFormData(prev => ({ ...prev, [name]: value }));
    setError('');
  };

  const handleLogin = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsLoading(true);
    setError('');

    try {
      // 1. Kirim data login ke backend (token-based auth, no CSRF needed)
      const response = await api.post("/login", {
        email: formData.login,
        password: formData.password,
      });

      // 2. Jika sukses, backend akan kirim token dan user data
      const { token, user, roles } = response.data;

      // 3. Simpan data di Local Storage
      localStorage.setItem("token", token);
      localStorage.setItem("user", JSON.stringify(user));
      localStorage.setItem("userRoles", JSON.stringify(roles));

      // 4. Update user in storage
      setCurrentUser(user);

      // 5. Panggil prop onLogin untuk update state di App.tsx
      onLogin(user);

      toast.success(`Selamat datang, ${user.name}!`);

      // 6. Arahkan (navigate) user berdasarkan role
      if (roles.includes("super_admin") || roles.includes("admin_layanan")) {
        navigate("/admin-dashboard"); // Rute dashboard admin
      } else if (roles.includes("teknisi")) {
        navigate("/teknisi-dashboard"); // Rute dashboard teknisi
      } else {
        navigate("/dashboard"); // Rute user biasa
      }

    } catch (err: any) {
      console.error("Login gagal:", err);
      // Ambil pesan error dari backend
      const message = err.response?.data?.errors?.email?.[0] 
                    || err.response?.data?.message 
                    || "Email atau password salah.";
      setError(message);
    } finally {
      setIsLoading(false);
    }
  };

  const handleForgotPassword = async (e: React.FormEvent) => {
    e.preventDefault();
    setIsLoading(true);

    await new Promise(resolve => setTimeout(resolve, 1000));

    const users = getUsers();
    const userExists = users.find(u => u.email === forgotPasswordEmail.toLowerCase());
    
    if (userExists) {
      // In production, this would send an actual email
      const resetToken = Math.random().toString(36).substring(2, 15);
      const resetTokens = JSON.parse(localStorage.getItem('bps_ntb_reset_tokens') || '{}');
      const expiryTime = new Date();
      expiryTime.setHours(expiryTime.getHours() + 1); // 1 hour expiry
      
      resetTokens[forgotPasswordEmail] = {
        token: resetToken,
        expiry: expiryTime.toISOString(),
      };
      
      localStorage.setItem('bps_ntb_reset_tokens', JSON.stringify(resetTokens));
      
      // Log the action
      addAuditLog({
        userId: userExists.id,
        action: 'PASSWORD_RESET_REQUESTED',
        details: `Password reset requested for ${forgotPasswordEmail}`,
      });

      toast.success('Link reset password telah dikirim ke email Anda (Check console for demo)');
      console.log(`Reset Password Link (Demo): /reset-password?token=${resetToken}&email=${forgotPasswordEmail}`);
      setResetSuccess(true);
    } else {
      toast.error('Email tidak ditemukan dalam sistem');
    }

    setIsLoading(false);
  };

  if (showForgotPassword) {
    return (
      <div className="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-blue-50 via-white to-blue-50">
        <motion.div
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.5 }}
        >
          <Card className="w-full max-w-md shadow-xl">
            <CardHeader className="text-center space-y-4">
              <motion.div 
                className="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-blue-500 to-blue-600 shadow-lg"
                whileHover={{ scale: 1.05 }}
                transition={{ type: "spring", stiffness: 400 }}
              >
                <Mail className="h-10 w-10 text-white" />
              </motion.div>
              <div>
                <CardTitle className="text-2xl">Reset Password</CardTitle>
                <CardDescription className="mt-2">
                  {resetSuccess 
                    ? 'Link reset password telah dikirim' 
                    : 'Masukkan email terdaftar untuk reset password'}
                </CardDescription>
              </div>
            </CardHeader>

            {!resetSuccess ? (
              <form onSubmit={handleForgotPassword}>
                <CardContent className="space-y-4">
                  <div className="space-y-2">
                    <Label htmlFor="email">Email</Label>
                    <Input
                      id="email"
                      type="email"
                      value={forgotPasswordEmail}
                      onChange={(e) => setForgotPasswordEmail(e.target.value)}
                      placeholder="nama@bps-ntb.go.id"
                      required
                    />
                  </div>
                  
                  <Alert>
                    <AlertCircle className="h-4 w-4" />
                    <AlertDescription className="text-sm">
                      Link reset password akan dikirim ke email Anda dan berlaku selama 1 jam
                    </AlertDescription>
                  </Alert>
                </CardContent>
                <CardFooter className="flex flex-col space-y-2">
                  <Button type="submit" className="w-full" disabled={isLoading}>
                    {isLoading ? 'Mengirim...' : 'Kirim Link Reset'}
                  </Button>
                  <Button 
                    type="button" 
                    variant="ghost" 
                    className="w-full"
                    onClick={() => {
                      setShowForgotPassword(false);
                      setResetSuccess(false);
                      setForgotPasswordEmail('');
                    }}
                  >
                    Kembali ke Login
                  </Button>
                </CardFooter>
              </form>
            ) : (
              <CardContent className="space-y-4">
                <div className="bg-green-50 border border-green-200 rounded-lg p-4 text-center">
                  <p className="text-green-800">
                    Email reset password telah dikirim ke <strong>{forgotPasswordEmail}</strong>
                  </p>
                  <p className="text-sm text-green-600 mt-2">
                    Silakan cek inbox Anda dan klik link yang diberikan
                  </p>
                </div>
                <Button 
                  variant="outline" 
                  className="w-full"
                  onClick={() => {
                    setShowForgotPassword(false);
                    setResetSuccess(false);
                    setForgotPasswordEmail('');
                  }}
                >
                  Kembali ke Login
                </Button>
              </CardContent>
            )}
          </Card>
        </motion.div>
      </div>
    );
  }

  return (
    <div className="min-h-screen flex items-center justify-center p-4 bg-gradient-to-br from-blue-50 via-white to-blue-50">
      <motion.div
        initial={{ opacity: 0, y: 20 }}
        animate={{ opacity: 1, y: 0 }}
        transition={{ duration: 0.5 }}
        className="w-full max-w-md"
      >
        <Card className="shadow-xl">
          <CardHeader className="text-center space-y-4">
            <motion.div 
              className="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-gradient-to-br from-blue-500 to-blue-600 shadow-lg"
              whileHover={{ scale: 1.05, rotate: 5 }}
              transition={{ type: "spring", stiffness: 400 }}
            >
              <Building className="h-10 w-10 text-white" />
            </motion.div>
            <div>
              <CardTitle className="text-2xl">Sistem Layanan Internal</CardTitle>
              <CardDescription className="mt-2">
                BPS Provinsi Nusa Tenggara Barat
              </CardDescription>
            </div>
          </CardHeader>

          <form onSubmit={handleLogin}>
            <CardContent className="space-y-4">
              <AnimatePresence mode="wait">
                {error && (
                  <motion.div
                    initial={{ opacity: 0, height: 0 }}
                    animate={{ opacity: 1, height: 'auto' }}
                    exit={{ opacity: 0, height: 0 }}
                  >
                    <Alert variant="destructive">
                      <AlertCircle className="h-4 w-4" />
                      <AlertDescription>{error}</AlertDescription>
                    </Alert>
                  </motion.div>
                )}
              </AnimatePresence>
              
              <div className="space-y-2">
                <Label htmlFor="login">Email</Label>
                <Input
                  id="login"
                  name="login"
                  type="email"
                  value={formData.login}
                  onChange={handleInputChange}
                  placeholder="nama@bps-ntb.go.id"
                  required
                  autoComplete="email"
                />
              </div>
              
              <div className="space-y-2">
                <Label htmlFor="password">Password</Label>
                <div className="relative">
                  <Input
                    id="password"
                    name="password"
                    type={showPassword ? 'text' : 'password'}
                    value={formData.password}
                    onChange={handleInputChange}
                    placeholder="Masukkan password"
                    required
                    autoComplete="current-password"
                  />
                  <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="absolute right-0 top-0 h-full px-3 py-2 hover:bg-transparent"
                    onClick={() => setShowPassword(!showPassword)}
                    tabIndex={-1}
                  >
                    {showPassword ? (
                      <EyeOff className="h-4 w-4 text-gray-400" />
                    ) : (
                      <Eye className="h-4 w-4 text-gray-400" />
                    )}
                  </Button>
                </div>
              </div>
              
              <div className="flex items-center justify-between">
                <div className="flex items-center space-x-2">
                  <Checkbox
                    id="remember"
                    checked={formData.rememberMe}
                    onCheckedChange={(checked) => 
                      setFormData(prev => ({ ...prev, rememberMe: !!checked }))
                    }
                  />
                  <Label htmlFor="remember" className="text-sm cursor-pointer">
                    Ingat Saya (30 hari)
                  </Label>
                </div>
                
                <Button
                  type="button"
                  variant="link"
                  className="px-0 text-sm"
                  onClick={() => setShowForgotPassword(true)}
                >
                  Lupa Password?
                </Button>
              </div>
            </CardContent>

            <CardFooter className="flex flex-col space-y-3">
              <Button 
                type="submit" 
                className="w-full bg-gradient-to-r from-blue-500 to-blue-600 hover:from-blue-600 hover:to-blue-700" 
                disabled={isLoading}
              >
                {isLoading ? 'Memverifikasi...' : 'Masuk'}
              </Button>
              <p className="text-center text-sm text-gray-500">
                Belum punya akun? Hubungi administrator untuk pendaftaran
              </p>
            </CardFooter>
          </form>
          
          
          
        </Card>

        <p className="text-center text-sm text-gray-500 mt-6">
          © 2025 BPS Provinsi Nusa Tenggara Barat
        </p>
        
        {/* Debug: Force Reload Data Button */}
        <div className="text-center mt-4">
          <Button
            type="button"
            variant="ghost"
            size="sm"
            className="text-xs text-gray-400 hover:text-gray-600"
            onClick={() => {
              if (window.confirm('Reset semua data ke default? Ini akan menghapus semua perubahan yang Anda buat.')) {
                localStorage.clear();
                window.location.reload();
              }
            }}
          >
            🔄 Reset Data ke Default
          </Button>
        </div>
      </motion.div>
    </div>
  );
};