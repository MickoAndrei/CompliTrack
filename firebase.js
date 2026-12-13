import { initializeApp } from "firebase/app";
import { getAuth } from "firebase/auth";
import { getFirestore } from "firebase/firestore";

// Your web app's Firebase configuration
const firebaseConfig = {
  apiKey: "YOUR_API_KEY", // Replace with your key from the console
  authDomain: "device-streaming-d325cef7.firebaseapp.com",
  projectId: "device-streaming-d325cef7",
  storageBucket: "device-streaming-d325cef7.firebasestorage.app",
  messagingSenderId: "577493122674",
  appId: "YOUR_APP_ID"    // Replace with your App ID from the console
};

// Initialize Firebase
const app = initializeApp(firebaseConfig);

// Initialize and export services for use across your application
export const auth = getAuth(app);
export const db = getFirestore(app);

