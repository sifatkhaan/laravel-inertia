import React from 'react'
import { useForm } from "@inertiajs/react";

function Login() {
  const { data, setData, post, processing, errors } = useForm({ email: "", password: "" });

  const handleSubmit = (e) => {
    e.preventDefault();
    post("/login", { onFinish: () => setData('password', '') });
  };

  return (
    <div className="flex items-center justify-center h-screen">
      <form onSubmit={handleSubmit} className="p-6 bg-white shadow-md rounded-md">
        <h2 className="text-xl font-bold mb-4">Login</h2>
        <input
          type="email"
          name="email"
          placeholder="Email"
          value={data.email}
          onChange={(e) => setData('email', e.target.value)}
          className="w-full border p-2 mb-1"
          required
        />
        {errors.email && <p className="text-red-500 text-sm mb-2">{errors.email}</p>}
        <input
          type="password"
          name="password"
          placeholder="Password"
          value={data.password}
          onChange={(e) => setData('password', e.target.value)}
          className="w-full border p-2 mb-1 mt-2"
          required
        />
        {errors.password && <p className="text-red-500 text-sm mb-2">{errors.password}</p>}
        <button type="submit" disabled={processing} className="bg-blue-500 text-white p-2 w-full rounded mt-2">
          {processing ? 'Logging in...' : 'Login'}
        </button>
      </form>
    </div>
  )
}

export default Login
