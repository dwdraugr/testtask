import js from "@eslint/js";
import { defineConfig, globalIgnores } from "eslint/config";
import nextVitals from "eslint-config-next/core-web-vitals";
import nextTs from "eslint-config-next/typescript";
import prettier from "eslint-config-prettier/flat";
import sonarjs from "eslint-plugin-sonarjs";
import unicorn from "eslint-plugin-unicorn";
import tseslint from "typescript-eslint";

const eslintConfig = defineConfig([
  globalIgnores([".next/**", "out/**", "build/**", "coverage/**", "next-env.d.ts"]),

  js.configs.recommended,

  // The frontend counterpart of phpstan level 10: type-aware rules that refuse
  // to let an untyped API response spread through the app.
  tseslint.configs.strictTypeChecked,
  tseslint.configs.stylisticTypeChecked,
  {
    languageOptions: {
      parserOptions: {
        projectService: true,
        tsconfigRootDir: import.meta.dirname,
      },
    },
  },

  ...nextVitals,
  ...nextTs,

  // Mess detection: the counterpart of phpmd.
  sonarjs.configs.recommended,
  unicorn.configs.recommended,

  {
    rules: {
      complexity: ["error", 10],
      "max-depth": ["error", 3],
      "max-params": ["error", 4],
      eqeqeq: ["error", "always"],
      "no-console": ["error", { allow: ["warn", "error"] }],

      // Money and points are numbers we format deliberately; the default
      // template-literal restriction only gets in the way of that.
      "@typescript-eslint/restrict-template-expressions": ["error", { allowNumber: true }],

      // Next.js file conventions dictate these names, and reason codes coming
      // from the API are snake_case by contract.
      "unicorn/filename-case": "off",
      "unicorn/prevent-abbreviations": "off",
      "unicorn/no-null": "off",
    },
  },

  // Config files are plain ESM outside the TypeScript project (allowJs is off),
  // so type-aware rules have no type information to work from.
  {
    files: ["**/*.mjs", "**/*.js"],
    extends: [tseslint.configs.disableTypeChecked],
  },

  {
    files: ["**/*.test.ts", "**/*.test.tsx", "vitest.setup.ts"],
    rules: {
      "sonarjs/no-duplicate-string": "off",
      "@typescript-eslint/no-non-null-assertion": "off",
    },
  },

  // Must stay last: turns off everything prettier already decides.
  prettier,
]);

export default eslintConfig;
