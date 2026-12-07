export default {
  testEnvironment: 'jsdom',
  roots: ['<rootDir>/tests/frontend'],
  setupFilesAfterEnv: ['<rootDir>/tests/frontend/setupTests.js'],
  moduleNameMapper: {
    '^@/(.*)$': '<rootDir>/resources/js/$1',
    '^@inertiajs/react$': '<rootDir>/tests/frontend/__mocks__/inertiaMock.js',
    '\\.(css|less|scss|sass)$': '<rootDir>/tests/frontend/__mocks__/styleMock.js',
  },
  transform: {
    '^.+\\.[jt]sx?$': 'babel-jest',
  },
  testMatch: ['**/*.test.{js,jsx}'],
};
