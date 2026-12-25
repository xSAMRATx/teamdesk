<?php
namespace App\Http\Controllers\Api;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
class AuthController extends ApiController {
 public function register(Request $request): JsonResponse {
  $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
  $data = $request->validate([
   'name'=>['required','string','max:100'],
   'email'=>['required','email','max:150','unique:users,email'],
   'password'=>['required','confirmed',Password::min(8)],
  ]);
  $user = User::create($data);
  return $this->ok(['user'=>$this->userData($user),'token'=>$user->createToken('teamdesk')->plainTextToken],'Account created.',201);
 }
 public function login(Request $request): JsonResponse {
  $data = $request->validate(['email'=>['required','email'],'password'=>['required','string']]);
  $user = User::where('email', strtolower(trim($data['email'])))->first();
  if (! $user || ! Hash::check($data['password'], $user->password)) {
   throw ValidationException::withMessages(['email'=>['These credentials do not match our records.']]);
  }
  return $this->ok(['user'=>$this->userData($user),'token'=>$user->createToken('teamdesk')->plainTextToken],'Welcome back.');
 }
 public function me(Request $request): JsonResponse { return $this->ok($this->userData($request->user())); }
 public function updateProfile(Request $request): JsonResponse {
  $data = $request->validate(['name'=>['required','string','max:100']]);
  $request->user()->update($data);
  return $this->ok($this->userData($request->user()),'Profile updated.');
 }
 public function logout(Request $request): JsonResponse {
  $request->user()->currentAccessToken()?->delete();
  return $this->ok(null,'Logged out.');
 }
}
